<script setup lang="ts">
import { computed, onMounted, ref } from "vue"
import { changeDesk, createPublicDesk, firstProblemOf, loadDeskDirectory, loadOpenDesks, type OpenDesk } from "../api/verba"
import { ApiError } from "../api/http"
import { t, tp } from "../i18n"
import { avatarUrlOf, refreshDesks, openTarget, joinOpenChat, startChatWith, verba, personName } from "../state/verba"
import PersonAvatar from "./PersonAvatar.vue"

const emit = defineEmits<{ close: [] }>()

type Tab = "browse" | "public" | "private"

const tab = ref<Tab>("browse")
const canCreate = computed(() => !!verba.settings?.is_verba_admin)
const directory = ref<{ id: number, name: string, topic?: string | null, member_count?: number | null, is_mine: boolean }[]>([])
const openDesks = ref<OpenDesk[]>([])
const query = ref("")
const name = ref("")
const description = ref("")
const memberIds = ref<number[]>([])
const memberQuery = ref("")
const isBusy = ref(false)
const problem = ref<string | null>(null)
const warning = ref<string | null>(null)

const visibleDirectory = computed(() => {
    const text = query.value.trim().toLowerCase()
    return directory.value.filter((desk) => !text || desk.name.toLowerCase().includes(text) || (desk.topic ?? "").toLowerCase().includes(text))
})
const visibleOpenDesks = computed(() => {
    const text = query.value.trim().toLowerCase()
    return openDesks.value.filter((desk) => !text || desk.name.toLowerCase().includes(text) || (desk.purpose ?? "").toLowerCase().includes(text))
})
const memberMatches = computed(() => {
    const text = memberQuery.value.trim().toLowerCase()
    return text ? verba.coworkers.filter((coworker) => coworker.name.toLowerCase().includes(text) && !memberIds.value.includes(coworker.id)).slice(0, 6) : []
})
const members = computed(() => verba.coworkers.filter((coworker) => memberIds.value.includes(coworker.id)))

function showLoadProblem(error: unknown) {
    if (!(error instanceof ApiError && error.status === 403)) {
        problem.value = firstProblemOf(error)
    }
}

onMounted(async () => {
    void loadOpenDesks().then((desks) => (openDesks.value = desks), showLoadProblem)
    try {
        directory.value = await loadDeskDirectory()
    } catch (error) {
        showLoadProblem(error)
    }
})

async function run(action: () => Promise<number | null>) {
    isBusy.value = true
    problem.value = null
    try {
        const channelId = await action()
        await refreshDesks().catch(() => undefined)
        if (channelId) {
            await openTarget({ kind: "slack", id: channelId })
        }
        if (!warning.value) {
            emit("close")
        }
    } catch (error) {
        problem.value = firstProblemOf(error)
    } finally {
        isBusy.value = false
    }
}

const join = (channelId: number) => run(async () => {
    await changeDesk(channelId, "join")
    return channelId
})

const joinOpen = (ulid: string) => run(async () => {
    await joinOpenChat(ulid)
    return null
})

const createPublic = () => run(async () => {
    const created = await createPublicDesk(name.value.trim(), description.value.trim())
    warning.value = created.warning ?? null
    return created.id
})

function createPrivate() {
    if (!memberIds.value.length) {
        problem.value = t("Add at least one person to this private V·Desk first.")
        return
    }
    void run(async () => {
        await startChatWith(memberIds.value, name.value.trim())
        return null
    })
}

function addMember(id: number) {
    memberIds.value.push(id)
    memberQuery.value = ""
    problem.value = null
}

const removeMember = (id: number) => (memberIds.value = memberIds.value.filter((memberId) => memberId !== id))
</script>

<template>
    <div class="dialog-backdrop" @click.self="emit('close')" @keydown.esc="emit('close')">
        <section class="dialog wide" role="dialog" :aria-label="t('V·Desks')">
            <h2>{{ t("V·Desks") }}</h2>
            <nav class="tabs">
                <button type="button" :class="{ active: tab === 'browse' }" @click="tab = 'browse'">{{ t("Browse V·Desks") }}</button>
                <template v-if="canCreate">
                    <button type="button" :class="{ active: tab === 'public' }" @click="tab = 'public'">{{ t("New public V·Desk") }}</button>
                    <button type="button" :class="{ active: tab === 'private' }" @click="tab = 'private'">{{ t("New private V·Desk") }}</button>
                </template>
            </nav>

            <template v-if="tab === 'browse'">
                <input v-model="query" :placeholder="t('Find a V·Desk')" :aria-label="t('Find a V·Desk')" autofocus>
                <div class="list">
                    <div v-for="desk in visibleOpenDesks" :key="desk.ulid" class="desk">
                        <span class="desk-text"><strong>{{ desk.is_team ? desk.name : `# ${desk.name}` }}</strong><span class="muted-text">{{ [desk.is_team ? t("V·Team") : desk.purpose, desk.member_count ? tp("1 member", ":count members", desk.member_count) : null].filter(Boolean).join(" · ") }}</span></span>
                        <button type="button" class="button primary" :disabled="isBusy" @click="joinOpen(desk.ulid)">{{ t("Join") }}</button>
                    </div>
                    <div v-for="desk in visibleDirectory" :key="desk.id" class="desk">
                        <span class="desk-text"><strong># {{ desk.name }}</strong><span class="muted-text">{{ desk.topic }}{{ desk.member_count ? ` · ${tp("1 member", ":count members", desk.member_count)}` : "" }}</span></span>
                        <button v-if="desk.is_mine" type="button" class="button" @click="openTarget({ kind: 'slack', id: desk.id }); emit('close')">{{ t("Open") }}</button>
                        <button v-else type="button" class="button primary" :disabled="isBusy" @click="join(desk.id)">{{ t("Join") }}</button>
                    </div>
                    <p v-if="!visibleDirectory.length && !visibleOpenDesks.length" class="muted-text">{{ t("No V·Desks match.") }}</p>
                </div>
                <p v-if="!canCreate" class="muted-text">{{ t("New V·Desks are set up by Verba admins. For a smaller group, start a group chat from Verbs.") }}</p>
            </template>

            <template v-else>
                <label><span>{{ t("Name") }} <span class="required">*</span></span><input v-model="name" maxlength="80" :placeholder="t('e.g. returns-team')"></label>
                <label v-if="tab === 'public'">{{ t("Description") }}<textarea v-model="description" rows="2" /></label>
                <template v-if="tab === 'private'">
                    <label>{{ t("Add people") }}<input v-model="memberQuery" :placeholder="t('Find people')"></label>
                    <div class="matches">
                        <button v-for="coworker in memberMatches" :key="coworker.id" type="button" class="button member-choice" @click="addMember(coworker.id)"><PersonAvatar :name="personName(coworker.id, coworker.name)" :url="avatarUrlOf(coworker.id)" :colour-id="coworker.id" :size="20" :radius="999" /> {{ personName(coworker.id, coworker.name) }}</button>
                    </div>
                    <div v-if="members.length" class="chosen">
                        <span v-for="member in members" :key="member.id" class="chosen-person"><PersonAvatar :name="personName(member.id, member.name)" :url="avatarUrlOf(member.id)" :colour-id="member.id" :size="18" :radius="999" />{{ personName(member.id, member.name) }}<button type="button" :aria-label="t('Remove :name', { name: personName(member.id, member.name) })" @click="removeMember(member.id)">×</button></span>
                    </div>
                    <p v-else class="muted-text">{{ t("Nobody added yet. Find people by name above.") }}</p>
                </template>
                <p v-if="warning" class="muted-text">{{ warning }}</p>
            </template>

            <p v-if="problem" class="problem">{{ problem }}</p>
            <div class="dialog-actions">
                <button type="button" class="button" @click="emit('close')">{{ warning ? t("Close") : t("Cancel") }}</button>
                <button v-if="tab === 'public'" type="button" class="button primary" :disabled="!name.trim() || isBusy" @click="createPublic">{{ t("Create public V·Desk") }}</button>
                <button v-if="tab === 'private'" type="button" class="button primary" :disabled="!name.trim() || isBusy" @click="createPrivate">{{ t("Create private V·Desk") }}</button>
            </div>
        </section>
    </div>
</template>

<style scoped>
.wide {
    width: min(560px, 94vw);
}

.tabs {
    display: flex;
    gap: 4px;
    border-bottom: 1px solid var(--chat-line);
}

.tabs button {
    border: 0;
    border-bottom: 2px solid transparent;
    background: transparent;
    padding: 6px 10px;
    font-size: 13px;
    color: var(--chat-muted);
}

.tabs button.active {
    color: var(--chat-text);
    font-weight: 700;
    border-bottom-color: var(--desk-accent);
}

.list {
    max-height: 340px;
    overflow: auto;
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.desk {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px;
    border-radius: 8px;
}

.desk:hover {
    background: var(--surface-soft);
}

.desk-text {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
}

.matches {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}
</style>

<style scoped>
.chosen {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

.chosen-person {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 3px 4px 3px 4px;
    border-radius: 999px;
    background: color-mix(in srgb, var(--desk-accent) 12%, var(--surface));
    font-size: 13px;
    font-weight: 700;
}

.member-choice {
    display: inline-flex;
    align-items: center;
    gap: 6px;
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
