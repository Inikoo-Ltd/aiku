<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from "vue"
import { firstProblemOf, loadPersonCard, setNickname, type PersonCard } from "../api/verba"
import { faCalendarAlt, faCheck, faChevronDown, faClock, faCommentDots, faMapPin, faPencil, faPhone, faTimes, faVideo } from "../icons"
import { localeTag, t } from "../i18n"
import { placeOf, timeApartFromMe, utcOffsetOf } from "../state/place"
import { startCallIn } from "../state/calls"
import { dayOf, timeOf } from "../state/messageText"
import { isOnline, isQuiet, presenceClass, nicknameOf, startChatWith, verba } from "../state/verba"
import Icon from "./Icon.vue"
import PersonAvatar from "./PersonAvatar.vue"

const props = defineProps<{ userId: number }>()
const emit = defineEmits<{ close: [] }>()

const card = ref<PersonCard | null>(null)
const savedNickname = ref(verba.settings?.nicknames?.[String(props.userId)] ?? "")
const nickname = ref(savedNickname.value)
const problem = ref<string | null>(null)
const isSaving = ref(false)
const justSaved = ref(false)
const isCallMenuOpen = ref(false)

const online = computed(() => isOnline(props.userId))
const displayName = computed(() => (card.value ? nicknameOf(card.value.id, card.value.name) : ""))
const hasNickname = computed(() => !!savedNickname.value && card.value && savedNickname.value !== card.value.name)
const localTime = computed(() => (card.value?.timezone ? new Intl.DateTimeFormat(localeTag(), { hour: "numeric", minute: "2-digit", timeZone: card.value.timezone }).format(new Date()) : null))
const utcOffset = computed(() => (card.value?.timezone ? utcOffsetOf(card.value.timezone) : null))
const timeApart = computed(() => (card.value?.timezone ? timeApartFromMe(card.value.timezone) : null))
const lastSeen = computed(() => (card.value?.last_active_at ? new Date(card.value.last_active_at * 1000).toISOString() : null))
const presenceLine = computed(() => (isQuiet(props.userId) ? t("Do not disturb") : online.value ? t("Active now") : lastSeen.value ? t("Last seen :day at :time", { day: dayOf(lastSeen.value), time: timeOf(lastSeen.value) }) : t("Away")))
const isEditingName = ref(false)
const nameInput = ref<HTMLInputElement | null>(null)

async function startEditingName() {
    nickname.value = savedNickname.value || card.value?.name || ""
    isEditingName.value = true
    await nextTick()
    nameInput.value?.select()
}

function cancelEditingName() {
    isEditingName.value = false
    nickname.value = savedNickname.value
}

async function finishEditingName() {
    const value = nickname.value.trim()
    const nicknameToSave = !value || value === card.value?.name ? "" : value
    if (nicknameToSave !== savedNickname.value) {
        await saveNickname(nicknameToSave)
    }
    if (!problem.value) {
        isEditingName.value = false
    }
}

const canCall = computed(() => !!verba.settings?.calls_enabled)

onMounted(async () => {
    try {
        card.value = await loadPersonCard(props.userId)
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
})

async function run(action: () => Promise<unknown>) {
    problem.value = null
    try {
        await action()
        emit("close")
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
}

const message = () => run(() => startChatWith([verba.myId, props.userId]))

const call = (kind: "voice" | "video") => run(async () => {
    await startChatWith([verba.myId, props.userId])
    const target = verba.active
    if (target?.kind === "verba") {
        await startCallIn(target.ulid, kind)
    }
})

async function saveNickname(value = nickname.value.trim()) {
    problem.value = null
    isSaving.value = true
    try {
        const nicknames = await setNickname(props.userId, value || null)
        if (verba.settings) {
            verba.settings.nicknames = nicknames
        }
        savedNickname.value = value
        nickname.value = value
        justSaved.value = true
        window.setTimeout(() => (justSaved.value = false), 1800)
    } catch (error) {
        problem.value = firstProblemOf(error)
    } finally {
        isSaving.value = false
    }
}
</script>

<template>
    <div class="dialog-backdrop" @click.self="emit('close')" @keydown.esc="emit('close')">
        <section class="profile" role="dialog" :aria-label="displayName || t('Profile')">
            <button type="button" class="close icon-button" :aria-label="t('Close')" @click="emit('close')"><Icon :icon="faTimes" /></button>

            <div v-if="!card && !problem" class="head">
                <span class="skeleton" style="width: 88px; height: 88px; border-radius: 16px; flex: none" />
                <span class="lines">
                    <span class="skeleton" style="width: 160px; height: 18px" />
                    <span class="skeleton" style="width: 120px; height: 12px" />
                    <span class="skeleton" style="width: 90px; height: 12px" />
                </span>
            </div>

            <template v-if="card">
                <div class="head">
                    <span class="avatar">
                        <PersonAvatar :name="card.name" :url="card.avatar?.original" :colour-id="card.id" :size="88" :radius="16" />
                        <span class="presence" :class="presenceClass(userId)" :aria-label="isQuiet(userId) ? t('Do not disturb') : online ? t('Online') : t('Offline')" />
                    </span>
                    <div class="lines">
                        <form v-if="isEditingName" class="name-edit" @submit.prevent="finishEditingName" @keydown.esc.stop.prevent="cancelEditingName">
                            <input ref="nameInput" v-model="nickname" maxlength="40" :placeholder="card.name" :aria-label="t('Nickname')">
                            <button type="submit" class="icon-button confirm" :aria-label="t('Save nickname')" :disabled="isSaving"><Icon :icon="faCheck" /></button>
                            <button type="button" class="icon-button" :aria-label="t('Cancel')" @click="cancelEditingName"><Icon :icon="faTimes" /></button>
                        </form>
                        <p v-if="isEditingName" class="name-hint">{{ t("Nickname, only you see it. Enter saves, Esc cancels. Leave it empty to use their name.") }}</p>
                        <div v-else class="name-line">
                            <h2>{{ displayName }}</h2>
                            <button v-if="!card.is_me" type="button" class="icon-button edit-name" :title="hasNickname ? t('Change nickname') : t('Give a nickname')" :aria-label="hasNickname ? t('Change nickname') : t('Give a nickname')" @click="startEditingName"><Icon :icon="faPencil" /></button>
                            <span v-if="justSaved" class="saved-tick">{{ t("Saved") }}</span>
                        </div>
                        <p v-if="hasNickname" class="real-name">{{ card.name }}</p>
                        <p v-if="card.organisations?.length" class="organisations">
                            <span v-for="organisation in card.organisations" :key="organisation.slug" class="organisation"><span class="code">{{ organisation.code }}</span>{{ organisation.name }}</span>
                        </p>
                        <p class="presence-line" :class="{ online }">{{ presenceLine }}</p>
                    </div>
                </div>

                <p v-if="card.status?.emoji || card.status?.text" class="status"><span class="status-emoji">{{ card.status.emoji || "💬" }}</span>{{ card.status.text }}</p>

                <div v-if="!card.is_me" class="actions">
                    <button type="button" class="button primary" @click="message"><Icon :icon="faCommentDots" /> {{ t("Message") }}</button>
                    <div v-if="canCall" class="split">
                        <button type="button" class="button" @click="call('voice')"><Icon :icon="faPhone" /> {{ t("Call") }}</button>
                        <button type="button" class="button chevron" :class="{ open: isCallMenuOpen }" :aria-label="t('More call options')" @click="isCallMenuOpen = !isCallMenuOpen"><Icon :icon="faChevronDown" /></button>
                        <div v-if="isCallMenuOpen" class="menu call-options" role="menu">
                            <button type="button" role="menuitem" @click="call('voice')"><Icon :icon="faPhone" /> {{ t("Voice call") }}</button>
                            <button type="button" role="menuitem" @click="call('video')"><Icon :icon="faVideo" /> {{ t("Video call") }}</button>
                        </div>
                    </div>
                </div>

                <dl v-if="localTime || card.leave_until || card.workplace" class="details">
                    <div v-if="localTime">
                        <dt><Icon :icon="faClock" /> {{ t("Local time") }}</dt>
                        <dd>
                            {{ localTime }}<span v-if="utcOffset" class="offset">{{ utcOffset }}</span>
                            <span v-if="card.is_outside_hours || timeApart" class="muted sub">{{ [timeApart, card.is_outside_hours ? t("outside working hours") : null].filter(Boolean).join(" · ") }}</span>
                        </dd>
                    </div>
                    <div v-if="card.workplace">
                        <dt><Icon :icon="faMapPin" /> {{ t("Office") }}</dt>
                        <dd>
                            {{ card.workplace.name }}
                            <span v-if="placeOf(card.workplace)" class="muted sub">{{ placeOf(card.workplace) }}</span>
                        </dd>
                    </div>
                    <div v-if="card.leave_until">
                        <dt><Icon :icon="faCalendarAlt" /> {{ t("On leave") }}</dt>
                        <dd>{{ t("Until :date", { date: dayOf(card.leave_until) }) }}</dd>
                    </div>
                </dl>
            </template>

            <p v-if="problem" class="problem">{{ problem }}</p>
        </section>
    </div>
</template>

<style scoped>
.profile {
    position: relative;
    width: min(440px, 92vw);
    background: var(--surface);
    color: var(--chat-text);
    border: 1px solid var(--chat-line);
    border-radius: 16px;
    box-shadow: 0 24px 64px rgba(17, 12, 34, 0.28);
    padding: 24px;
    display: flex;
    flex-direction: column;
    gap: 18px;
    animation: pop-in 0.16s var(--ease-out);
}

.close {
    position: absolute;
    top: 12px;
    right: 12px;
}

.head {
    display: flex;
    gap: 18px;
    align-items: center;
    padding-right: 28px;
}

.avatar {
    position: relative;
    flex: none;
}

.presence {
    position: absolute;
    right: -3px;
    bottom: -3px;
    width: 18px;
    height: 18px;
    border-radius: 50%;
    border: 3px solid var(--surface);
    background: #8e8c99;
}

.presence.online {
    background: #2bac76;
}

.presence.quiet {
    background: #e01e5a;
}

.lines {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 5px;
}

h2 {
    margin: 0;
    font-size: 20px;
    font-weight: 900;
    letter-spacing: -0.01em;
    overflow-wrap: anywhere;
}

.lines p {
    margin: 0;
}

.real-name {
    font-size: 13px;
    color: var(--chat-muted);
}

.organisations {
    display: flex;
    flex-wrap: wrap;
    gap: 6px 10px;
    font-size: 13px;
}

.organisation {
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

.code {
    padding: 0 5px;
    border-radius: 4px;
    background: color-mix(in srgb, var(--desk-accent) 18%, var(--surface));
    font-size: 10px;
    font-weight: 900;
    line-height: 16px;
}

.presence-line {
    font-size: 13px;
    color: var(--chat-muted);
}

.presence-line.online {
    color: #2bac76;
    font-weight: 700;
}

.status {
    margin: 0;
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px 12px;
    border-radius: 10px;
    background: var(--surface-soft);
    font-size: 14px;
}

.status-emoji {
    font-size: 18px;
}

.actions {
    display: flex;
    gap: 8px;
}

.actions > .button,
.split {
    flex: 1;
}

.actions .button {
    height: 36px;
}

.split {
    position: relative;
    display: flex;
}

.split .button:first-child {
    flex: 1;
    border-top-right-radius: 0;
    border-bottom-right-radius: 0;
}

.split .button:first-child .verba-icon {
    color: #2bac76;
}

.split .chevron {
    width: 36px;
    padding: 0;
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

.call-options {
    top: calc(100% + 4px);
    right: 0;
    min-width: 180px;
}

.details {
    margin: 0;
    border-top: 1px solid var(--chat-line);
    padding-top: 6px;
    display: flex;
    flex-direction: column;
}

.details > div {
    display: grid;
    grid-template-columns: 120px 1fr;
    gap: 12px;
    align-items: baseline;
    padding: 9px 0;
}

.details > div + div {
    border-top: 1px solid var(--chat-line-soft);
}

dt {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 13px;
    color: var(--chat-muted);
}

dd {
    margin: 0;
    font-size: 14px;
    min-width: 0;
}

.muted {
    color: var(--chat-muted);
}

.offset {
    margin-left: 8px;
    padding: 1px 6px;
    border-radius: 5px;
    background: var(--surface-soft);
    color: var(--chat-muted);
    font-size: 11px;
    font-weight: 600;
    vertical-align: 1px;
}

.sub {
    display: block;
    margin-top: 2px;
    font-size: 12px;
}

.name-line {
    display: flex;
    align-items: center;
    gap: 4px;
    min-width: 0;
}

.edit-name {
    width: 28px;
    height: 28px;
    font-size: 13px;
    opacity: 0.6;
}

.name-line:hover .edit-name,
.edit-name:focus-visible {
    opacity: 1;
}

.saved-tick {
    font-size: 12px;
    font-weight: 700;
    color: #2bac76;
    animation: fade-up 0.2s var(--ease-out);
}

.name-edit {
    display: flex;
    align-items: center;
    gap: 2px;
    border: 1px solid var(--desk-accent);
    border-radius: var(--radius);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--desk-accent) 18%, transparent);
    padding: 2px 2px 2px 10px;
    animation: fade-in-soft 0.12s ease-out;
}

.name-edit input {
    flex: 1;
    min-width: 0;
    border: 0;
    outline: none;
    background: transparent;
    color: var(--chat-text);
    font-size: 18px;
    font-weight: 900;
    padding: 2px 0;
}

.name-edit .confirm {
    color: #2bac76;
}

.name-hint {
    font-size: 12px;
    color: var(--chat-faint);
}
</style>
