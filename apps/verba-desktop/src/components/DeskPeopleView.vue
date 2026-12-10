<script setup lang="ts">
import { computed, ref, watch } from "vue"
import type { Participant, SlackDeskMember } from "../api/types"
import { firstProblemOf, loadSlackMembers } from "../api/verba"
import { t, tp } from "../i18n"
import { coworkerById } from "../state/verba"
import ChatPeopleView from "./ChatPeopleView.vue"

const props = defineProps<{ channelId: number }>()
const emit = defineEmits<{ person: [userId: number] }>()

const members = ref<SlackDeskMember[] | null>(null)
const problem = ref<string | null>(null)

watch(() => props.channelId, async (channelId) => {
    members.value = null
    problem.value = null
    try {
        const loaded = await loadSlackMembers(channelId)
        if (props.channelId === channelId) {
            members.value = loaded
        }
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
}, { immediate: true })

const inVerba = computed<Participant[]>(() => (members.value ?? [])
    .filter((member) => member.user_id && !member.is_bot)
    .map((member) => ({ id: member.user_id!, name: member.name, handle: coworkerById(member.user_id)?.handle ?? null, avatar: member.avatar ?? null })))
const notInVerba = computed(() => (members.value ?? []).filter((member) => !member.user_id && !member.is_bot))
const bots = computed(() => (members.value ?? []).filter((member) => member.is_bot))
</script>

<template>
    <div class="desk-people">
        <p v-if="problem" class="problem">{{ problem }}</p>
        <p v-else-if="!members" class="muted-text loading">{{ t("Loading…") }}</p>
        <template v-else>
            <ChatPeopleView v-if="inVerba.length" :participants="inVerba" @person="(userId) => emit('person', userId)" />
            <section v-if="notInVerba.length" class="others">
                <h3>{{ tp(":count person not in Verba", ":count people not in Verba", notInVerba.length) }}</h3>
                <p class="muted-text">{{ t("They are in this channel on Slack but have no aiku account linked, so only their Slack name is known.") }}</p>
                <ul>
                    <li v-for="member in notInVerba" :key="member.key">{{ member.name }}</li>
                </ul>
            </section>
            <section v-if="bots.length" class="others">
                <h3>{{ tp(":count app", ":count apps", bots.length) }}</h3>
                <ul>
                    <li v-for="member in bots" :key="member.key">{{ member.name }}</li>
                </ul>
            </section>
        </template>
    </div>
</template>

<style scoped>
.desk-people {
    flex: 1;
    min-height: 0;
    overflow-y: auto;
}

.loading,
.problem {
    margin: 24px;
}

.others {
    margin: 8px 24px 24px;
}

h3 {
    margin: 0 0 4px;
    font-size: 13px;
    font-weight: 700;
    color: var(--chat-muted);
}

ul {
    margin: 8px 0 0;
    padding: 0;
    list-style: none;
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

li {
    padding: 4px 10px;
    border: 1px solid var(--chat-line);
    border-radius: 999px;
    font-size: 13px;
}
</style>
