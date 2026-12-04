<script setup lang="ts">
import { computed, onMounted, ref } from "vue"
import { firstProblemOf, loadPersonCard, setNickname, type PersonCard } from "../api/verba"
import { faComments, faPhone, faVideo } from "../icons"
import { startCallIn } from "../state/calls"
import { dayOf, timeOf } from "../state/messageText"
import { isOnline, startChatWith, verba } from "../state/verba"
import Icon from "./Icon.vue"
import PersonAvatar from "./PersonAvatar.vue"

const props = defineProps<{ userId: number }>()
const emit = defineEmits<{ close: [] }>()

const card = ref<PersonCard | null>(null)
const nickname = ref(verba.settings?.nicknames?.[String(props.userId)] ?? "")
const problem = ref<string | null>(null)

const localTime = computed(() => (card.value?.timezone ? new Intl.DateTimeFormat(undefined, { hour: "2-digit", minute: "2-digit", timeZone: card.value.timezone }).format(new Date()) : null))
const lastSeen = computed(() => (card.value?.last_active_at ? new Date(card.value.last_active_at * 1000).toISOString() : null))

onMounted(async () => {
    try {
        card.value = await loadPersonCard(props.userId)
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
})

async function run(action: () => Promise<unknown>, closeAfter = true) {
    problem.value = null
    try {
        await action()
        if (closeAfter) {
            emit("close")
        }
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
}

async function callWith(kind: "voice" | "video") {
    await run(async () => {
        await startChatWith([verba.myId, props.userId])
        const target = verba.active
        if (target?.kind === "verba") {
            await startCallIn(target.ulid, kind)
        }
    })
}

const saveNickname = () => run(async () => {
    const nicknames = await setNickname(props.userId, nickname.value.trim() || null)
    if (verba.settings) {
        verba.settings.nicknames = nicknames
    }
}, false)
</script>

<template>
    <div class="dialog-backdrop" @click.self="emit('close')" @keydown.esc="emit('close')">
        <section class="dialog person" role="dialog" aria-label="Profile">
            <p v-if="!card && !problem" class="muted-text">Loading…</p>
            <template v-if="card">
                <div class="head">
                    <PersonAvatar :name="card.name" :url="card.avatar?.original" :colour-id="card.id" :size="72" :radius="14" />
                    <div>
                        <h2>{{ card.name }}</h2>
                        <p class="muted-text">{{ card.organisations?.map((organisation) => organisation.name).join(", ") }}</p>
                        <p v-if="card.status?.text || card.status?.emoji">{{ card.status.emoji }} {{ card.status.text }}</p>
                        <p class="muted-text">
                            {{ isOnline(card.id) ? "Online" : lastSeen ? `Offline · last seen ${dayOf(lastSeen)} ${timeOf(lastSeen)}` : "Offline" }}
                            <template v-if="localTime"> · {{ localTime }} local time{{ card.is_outside_hours ? ", outside working hours" : "" }}</template>
                        </p>
                        <p v-if="card.leave_until" class="muted-text">On leave until {{ dayOf(card.leave_until) }}</p>
                    </div>
                </div>
                <div v-if="!card.is_me" class="actions">
                    <button type="button" class="button" @click="run(() => startChatWith([verba.myId, card!.id]))"><Icon :icon="faComments" /> Message</button>
                    <button v-if="verba.settings?.calls_enabled" type="button" class="button" @click="callWith('voice')"><Icon :icon="faPhone" /> Voice call</button>
                    <button v-if="verba.settings?.calls_enabled" type="button" class="button" @click="callWith('video')"><Icon :icon="faVideo" /> Video call</button>
                </div>
                <label v-if="!card.is_me">Nickname (only you see it)
                    <span class="nickname"><input v-model="nickname" maxlength="40" :placeholder="card.name"><button type="button" class="button" @click="saveNickname">Save</button><button v-if="nickname" type="button" class="button" @click="nickname = ''; saveNickname()">Use their own name</button></span>
                </label>
            </template>
            <p v-if="problem" class="problem">{{ problem }}</p>
            <div class="dialog-actions"><button type="button" class="button" @click="emit('close')">Close</button></div>
        </section>
    </div>
</template>

<style scoped>
.head {
    display: flex;
    gap: 16px;
    align-items: flex-start;
}

.head h2 {
    margin: 0;
}

.head p {
    margin: 2px 0;
}

.actions {
    display: flex;
    gap: 8px;
}

.actions .button {
    display: inline-flex;
    gap: 6px;
    align-items: center;
}

.nickname {
    display: flex;
    gap: 6px;
}

.nickname input {
    flex: 1;
}
</style>
