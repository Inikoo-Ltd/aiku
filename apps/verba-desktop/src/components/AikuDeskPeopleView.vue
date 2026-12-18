<script setup lang="ts">
import { computed, ref, watch } from "vue"
import type { Conversation, Participant } from "../api/types"
import { firstProblemOf, inviteToDesk, leaveDesk, removeDeskPhoto, removeFromDesk, saveDeskPhoto, saveDeskSettings } from "../api/verba"
import { t } from "../i18n"
import { faCamera, faSignOut, faUserPlus } from "../icons"
import { avatarUrlOf, nicknameOf, personName, takeDeskUpdate, verba } from "../state/verba"
import ChatPeopleView from "./ChatPeopleView.vue"
import Icon from "./Icon.vue"
import PersonAvatar from "./PersonAvatar.vue"

const props = defineProps<{ conversation: Conversation }>()
const emit = defineEmits<{ person: [userId: number] }>()

const isIn = computed(() => !props.conversation.my_left_at && props.conversation.participants.some((participant) => participant.id === verba.myId))
const canManage = computed(() => isIn.value && !!props.conversation.can_manage)
const canInvite = computed(() => isIn.value && !!props.conversation.can_invite)
const creator = computed(() => props.conversation.participants.find((participant) => participant.id === props.conversation.creator_id) ?? null)

const problem = ref<string | null>(null)
const notice = ref<string | null>(null)
const isBusy = ref(false)
const removing = ref<Participant | null>(null)
const isLeaving = ref(false)
const isInviting = ref(false)
const photoInput = ref<HTMLInputElement | null>(null)

watch(() => props.conversation.ulid, () => {
    problem.value = null
    notice.value = null
    removing.value = null
    isLeaving.value = false
    isInviting.value = false
})

async function run(action: () => Promise<void>) {
    isBusy.value = true
    problem.value = null
    notice.value = null
    try {
        await action()
    } catch (error) {
        problem.value = firstProblemOf(error)
    } finally {
        isBusy.value = false
    }
}

const confirmRemove = () => run(async () => {
    const person = removing.value
    if (!person) {
        return
    }
    takeDeskUpdate(await removeFromDesk(props.conversation.ulid, person.id))
    removing.value = null
})

const setMembersCanInvite = (value: boolean) => run(async () => {
    takeDeskUpdate(await saveDeskSettings(props.conversation.ulid, value))
})

function choosePhoto(event: Event) {
    const input = event.target as HTMLInputElement
    const file = input.files?.[0]
    input.value = ""
    if (file) {
        void run(async () => takeDeskUpdate(await saveDeskPhoto(props.conversation.ulid, file)))
    }
}

const removePhoto = () => run(async () => takeDeskUpdate(await removeDeskPhoto(props.conversation.ulid)))

const confirmLeave = () => run(async () => {
    await leaveDesk(props.conversation.ulid)
    props.conversation.my_left_at = new Date().toISOString()
    props.conversation.participants = props.conversation.participants.filter((participant) => participant.id !== verba.myId)
    props.conversation.can_invite = false
    props.conversation.can_manage = false
    isLeaving.value = false
})

const inviteQuery = ref("")
const inviteIds = ref<number[]>([])
const memberIds = computed(() => new Set(props.conversation.participants.map((participant) => participant.id)))
const inviteMatches = computed(() => {
    const text = inviteQuery.value.trim().toLowerCase()
    return text ? verba.coworkers.filter((coworker) => coworker.name.toLowerCase().includes(text) && !memberIds.value.has(coworker.id) && !inviteIds.value.includes(coworker.id)).slice(0, 6) : []
})
const invitees = computed(() => verba.coworkers.filter((coworker) => inviteIds.value.includes(coworker.id)))

function openInvite() {
    inviteQuery.value = ""
    inviteIds.value = []
    problem.value = null
    isInviting.value = true
}

function addInvitee(id: number) {
    inviteIds.value.push(id)
    inviteQuery.value = ""
}

const sendInvites = () => run(async () => {
    const response = await inviteToDesk(props.conversation.ulid, inviteIds.value)
    takeDeskUpdate(response.data)
    inviteIds.value = []
    if (response.not_invited) {
        notice.value = response.not_invited
    }
    isInviting.value = false
})
</script>

<template>
    <div class="desk-people">
        <section class="desk-card">
            <span class="photo-wrap">
                <PersonAvatar :name="conversation.name ?? ''" :url="conversation.image?.original ?? null" :colour-id="0" :size="64" :radius="999" />
                <button v-if="canManage" type="button" class="photo-button" :disabled="isBusy" :title="conversation.image ? t('Change the photo') : t('Add a photo')" :aria-label="conversation.image ? t('Change the photo') : t('Add a photo')" @click="photoInput?.click()"><Icon :icon="faCamera" /></button>
                <input v-if="canManage" ref="photoInput" type="file" accept="image/jpeg,image/png,image/gif,image/webp" hidden @change="choosePhoto">
            </span>
            <span class="desk-text">
                <strong>{{ conversation.name }}</strong>
                <span v-if="creator" class="muted-text">{{ t("Created by :name", { name: nicknameOf(creator.id, creator.name) }) }}</span>
                <button v-if="canManage && conversation.image" type="button" class="link-button" :disabled="isBusy" @click="removePhoto">{{ t("Remove the photo") }}</button>
            </span>
            <span class="desk-actions">
                <button v-if="canInvite" type="button" class="button primary" :disabled="isBusy" @click="openInvite"><Icon :icon="faUserPlus" /> {{ t("Invite people") }}</button>
                <button v-if="isIn" type="button" class="button" :disabled="isBusy" @click="isLeaving = true"><Icon :icon="faSignOut" /> {{ t("Leave") }}</button>
            </span>
        </section>

        <label v-if="canManage" class="desk-setting">
            <input type="checkbox" :checked="conversation.members_can_invite !== false" :disabled="isBusy" @change="setMembersCanInvite(conversation.members_can_invite === false)">
            <span>
                <strong>{{ t("Members can invite people") }}</strong>
                <span class="muted-text">{{ conversation.members_can_invite !== false ? t("Anyone in it can invite people and open it.") : t("Only you invite people and open it.") }}</span>
            </span>
        </label>

        <p v-if="problem" class="problem desk-message" role="alert">{{ problem }}</p>
        <p v-if="notice" class="muted-text desk-message" role="status">{{ notice }}</p>

        <ChatPeopleView :participants="conversation.participants" :creator-id="conversation.creator_id" :can-remove="canManage" @person="(userId) => emit('person', userId)" @remove="(person) => (removing = person)" />

        <div v-if="removing" class="dialog-backdrop" @click.self="removing = null" @keydown.esc="removing = null">
            <section class="dialog" role="dialog" :aria-label="t('Remove from this V·Desk')">
                <h2>{{ t("Remove :name?", { name: nicknameOf(removing.id, removing.name) }) }}</h2>
                <p>{{ t("They keep the messages up to now and get back in only if invited again.") }}</p>
                <p v-if="problem" class="problem">{{ problem }}</p>
                <div class="dialog-actions">
                    <button type="button" class="button" @click="removing = null">{{ t("Cancel") }}</button>
                    <button type="button" class="button danger" :disabled="isBusy" @click="confirmRemove">{{ t("Remove") }}</button>
                </div>
            </section>
        </div>

        <div v-if="isLeaving" class="dialog-backdrop" @click.self="isLeaving = false" @keydown.esc="isLeaving = false">
            <section class="dialog" role="dialog" :aria-label="t('Leave this V·Desk')">
                <h2>{{ t("Leave :name?", { name: conversation.name ?? "" }) }}</h2>
                <p>{{ conversation.is_open ? t("You keep the messages up to now and can join again at any time.") : t("You keep the messages up to now and get back in only if invited again.") }}</p>
                <p v-if="problem" class="problem">{{ problem }}</p>
                <div class="dialog-actions">
                    <button type="button" class="button" @click="isLeaving = false">{{ t("Cancel") }}</button>
                    <button type="button" class="button danger" :disabled="isBusy" @click="confirmLeave">{{ t("Leave") }}</button>
                </div>
            </section>
        </div>

        <div v-if="isInviting" class="dialog-backdrop" @click.self="isInviting = false" @keydown.esc="isInviting = false">
            <section class="dialog" role="dialog" :aria-label="t('Invite to :name', { name: conversation.name ?? '' })">
                <h2>{{ t("Invite to :name", { name: conversation.name ?? "" }) }}</h2>
                <label>{{ t("Add people") }}<input v-model="inviteQuery" :placeholder="t('Find people')" autofocus></label>
                <div class="matches">
                    <button v-for="coworker in inviteMatches" :key="coworker.id" type="button" class="button member-choice" @click="addInvitee(coworker.id)"><PersonAvatar :name="personName(coworker.id, coworker.name)" :url="avatarUrlOf(coworker.id)" :colour-id="coworker.id" :size="20" :radius="999" /> {{ personName(coworker.id, coworker.name) }}</button>
                </div>
                <div v-if="invitees.length" class="chosen">
                    <span v-for="invitee in invitees" :key="invitee.id" class="chosen-person"><PersonAvatar :name="personName(invitee.id, invitee.name)" :url="avatarUrlOf(invitee.id)" :colour-id="invitee.id" :size="18" :radius="999" />{{ personName(invitee.id, invitee.name) }}<button type="button" :aria-label="t('Remove :name', { name: personName(invitee.id, invitee.name) })" @click="inviteIds = inviteIds.filter((id) => id !== invitee.id)">×</button></span>
                </div>
                <p v-else class="muted-text">{{ t("Nobody added yet. Find people by name above.") }}</p>
                <p v-if="problem" class="problem">{{ problem }}</p>
                <div class="dialog-actions">
                    <button type="button" class="button" @click="isInviting = false">{{ t("Cancel") }}</button>
                    <button type="button" class="button primary" :disabled="!inviteIds.length || isBusy" @click="sendInvites">{{ t("Invite") }}</button>
                </div>
            </section>
        </div>
    </div>
</template>

<style scoped>
.desk-people {
    flex: 1;
    min-height: 0;
    overflow-y: auto;
    display: flex;
    flex-direction: column;
}

.desk-people :deep(.people-view) {
    flex: none;
    overflow: visible;
}

.desk-card {
    display: flex;
    align-items: center;
    gap: 14px;
    max-width: 980px;
    margin: 16px 24px 0;
}

.photo-wrap {
    position: relative;
    flex: none;
}

.photo-button {
    position: absolute;
    right: -4px;
    bottom: -4px;
    display: grid;
    place-items: center;
    width: 26px;
    height: 26px;
    border: 2px solid var(--surface);
    border-radius: 50%;
    background: var(--desk-accent);
    color: #fff;
}

.photo-button:disabled {
    opacity: 0.6;
}

.desk-text {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 2px;
}

.desk-text strong {
    font-size: 16px;
}

.link-button {
    border: 0;
    background: transparent;
    padding: 0;
    font-size: 12px;
    color: var(--chat-muted);
    text-decoration: underline;
}

.link-button:hover:not(:disabled) {
    color: var(--chat-text);
}

.desk-actions {
    display: flex;
    flex: none;
    gap: 8px;
}

.desk-actions .button {
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

.desk-setting {
    display: flex;
    gap: 10px;
    align-items: flex-start;
    max-width: 980px;
    margin: 14px 24px 0;
    border: 1px solid var(--chat-line);
    border-radius: 10px;
    background: var(--surface);
    padding: 10px 12px;
    cursor: pointer;
}

.desk-setting input {
    width: 16px;
    height: 16px;
    margin: 2px 0 0;
    flex: none;
    accent-color: var(--desk-accent);
    cursor: pointer;
}

.desk-setting > span {
    display: flex;
    flex-direction: column;
    gap: 2px;
    font-size: 14px;
}

.desk-message {
    margin: 10px 24px 0;
}

.matches,
.chosen {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

.member-choice {
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

.chosen-person {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 3px 4px;
    border-radius: 999px;
    background: color-mix(in srgb, var(--desk-accent) 12%, var(--surface));
    font-size: 13px;
    font-weight: 700;
}

.chosen-person button {
    border: 0;
    background: transparent;
    color: var(--chat-muted);
    width: 20px;
    height: 20px;
    border-radius: 50%;
    line-height: 1;
}

.chosen-person button:hover {
    background: var(--surface-hover);
    color: var(--chat-text);
}
</style>
