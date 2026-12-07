<script setup lang="ts">
import { onMounted, ref } from "vue"
import type { TeamReferendum, TeamRoom } from "../api/types"
import { addTeamVoteOption, castTeamVote, firstProblemOf, loadTeamRoom, proposeTeamVote } from "../api/verba"
import { dayOf } from "../state/messageText"
import { phrase, t, tp } from "../i18n"

const props = defineProps<{ ulid: string }>()

const room = ref<TeamRoom | null>(null)
const newOption = ref<Record<number, string>>({})
const problem = ref<string | null>(null)

const PHASES: Record<TeamReferendum["phase"], string> = { options: phrase("Collecting options"), voting: phrase("Voting"), counting: phrase("Counting"), decided: phrase("Decided") }
const KINDS: Record<TeamReferendum["kind"], string> = { name: phrase("Team name"), crest: phrase("Team crest"), independence: phrase("Independence") }

async function load() {
    try {
        room.value = await loadTeamRoom(props.ulid)
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
}

async function run(action: () => Promise<unknown>) {
    problem.value = null
    try {
        await action()
        await load()
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
}

function addOption(referendum: TeamReferendum) {
    const value = (newOption.value[referendum.id] ?? "").trim()
    if (!value) {
        return
    }
    newOption.value[referendum.id] = ""
    void run(() => addTeamVoteOption(referendum.id, referendum.kind === "independence" ? { region: value } : { name: value }))
}

onMounted(load)
</script>

<template>
    <div class="team-room">
        <p v-if="problem" class="problem">{{ problem }}</p>
        <p v-if="!room && !problem" class="muted-text">{{ t("Loading…") }}</p>
        <template v-if="room">
            <strong>{{ t("Team votes") }}</strong>
            <p class="muted-text">{{ t("Options are added for a day, then voting runs for a day. Most votes wins; a tie changes nothing.") }}</p>
            <button v-if="room.can_propose.name" type="button" class="button" @click="run(() => proposeTeamVote(ulid, 'name'))">{{ t("Propose a new name") }}</button>
            <article v-for="referendum in room.referendums" :key="referendum.id" class="referendum">
                <span class="muted-text">{{ t(KINDS[referendum.kind]) }}{{ referendum.organisation ? ` · ${referendum.organisation.name}` : "" }} · {{ referendum.votes_close_at ? t(":phase until :day", { phase: t(PHASES[referendum.phase]), day: dayOf(referendum.votes_close_at) }) : t(PHASES[referendum.phase]) }}</span>
                <div v-for="option in referendum.options" :key="option.id" class="option">
                    <span>{{ option.is_keep ? t("Keep as it is") : option.name || option.region || t("Crest") }}</span>
                    <span class="muted-text">{{ tp(":count vote", ":count votes", option.votes) }}</span>
                    <button v-if="referendum.may_vote" type="button" class="button" :class="{ primary: referendum.my_option_id === option.id }" @click="run(() => castTeamVote(referendum.id, option.id))">{{ referendum.my_option_id === option.id ? t("Your vote") : t("Vote") }}</button>
                </div>
                <form v-if="referendum.can_add_option && referendum.kind !== 'crest'" class="add" @submit.prevent="addOption(referendum)">
                    <input v-model="newOption[referendum.id]" :placeholder="referendum.kind === 'independence' ? t('Region') : t('Suggest a name')" maxlength="64">
                    <button type="submit" class="button">{{ t("Add") }}</button>
                </form>
            </article>
            <p v-if="!room.referendums.length" class="muted-text">{{ t("No votes right now.") }}</p>
        </template>
    </div>
</template>

<style scoped>
.team-room {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.referendum {
    border: 1px solid var(--chat-line);
    border-radius: 8px;
    padding: 8px 10px;
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.option {
    display: flex;
    gap: 8px;
    align-items: center;
    font-size: 14px;
}

.option span:first-child {
    flex: 1;
}

.add {
    display: flex;
    gap: 6px;
}

.add input {
    flex: 1;
    border: 1px solid var(--chat-line-strong);
    border-radius: 8px;
    padding: 5px 8px;
}
</style>
