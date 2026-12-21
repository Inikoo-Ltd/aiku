<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue"
import type { Team, TeamOption, TeamReferendum, TeamRoom } from "../api/types"
import { castTeamVote, firstProblemOf, loadTeamRoom, type TeamVoteKind } from "../api/verba"
import { t } from "../i18n"
import { faPlus } from "../icons"
import { localeTag } from "../i18n"
import Icon from "./Icon.vue"
import TeamCrest from "./TeamCrest.vue"
import TeamVoteDialog from "./TeamVoteDialog.vue"

const props = defineProps<{ ulid: string, name: string, team?: Team | null }>()

const room = ref<TeamRoom | null>(null)
const problem = ref<string | null>(null)
const votingOn = ref<number | null>(null)
const proposal = ref<{ kind: TeamVoteKind, referendumId: number | null, organisation: { id: number, name: string } | null } | null>(null)

const shopsThatMayLeave = computed(() => (room.value?.organisations ?? []).filter((organisation) => organisation.can_propose_independence))

async function load() {
    const ulid = props.ulid
    try {
        const loaded = await loadTeamRoom(ulid)
        if (ulid === props.ulid) {
            room.value = loaded
        }
    } catch (error) {
        problem.value = firstProblemOf(error)
    }
}

const canVote = (referendum: TeamReferendum) => referendum.phase === "voting" && referendum.may_vote

async function vote(referendum: TeamReferendum, option: TeamOption) {
    if (!canVote(referendum) || votingOn.value) {
        return
    }
    problem.value = null
    votingOn.value = referendum.id
    try {
        await castTeamVote(referendum.id, option.id)
        await load()
    } catch (error) {
        problem.value = firstProblemOf(error)
    } finally {
        votingOn.value = null
    }
}

const momentOf = (date: string | null | undefined) => (date ? new Date(date).toLocaleString(localeTag(), { weekday: "short", hour: "2-digit", minute: "2-digit" }) : "")

const voteTitle = (referendum: TeamReferendum) => (referendum.kind === "name" ? t("New name") : referendum.kind === "crest" ? t("New crest") : t("Independence of :organisation", { organisation: referendum.organisation ?? "" }))

function phaseLine(referendum: TeamReferendum): string {
    if (referendum.phase === "options") {
        return t("Adding options, voting starts :time", { time: momentOf(referendum.proposals_close_at) })
    }
    if (referendum.phase === "voting") {
        return t("Voting, closes :time", { time: momentOf(referendum.votes_close_at) })
    }
    if (referendum.phase === "counting") {
        return t("Counting the votes")
    }
    return {
        won: t("Decided"),
        tie: t("A tie: nothing changes"),
        kept: t("Kept as it is"),
        no_votes: t("Nobody voted: nothing changes"),
        refused: t("Won, but could not be applied"),
    }[referendum.outcome ?? "no_votes"]
}

function optionLabel(referendum: TeamReferendum, option: TeamOption): string {
    if (option.is_keep) {
        return referendum.kind === "independence" ? t("Stay together") : t("Keep as it is")
    }
    if (referendum.kind === "crest") {
        return t("This crest")
    }
    if (referendum.kind === "independence") {
        return t("Go independent as :name", { name: `${props.name} ${option.region ?? ""}`.trim() })
    }
    return option.name ?? ""
}

function saved() {
    proposal.value = null
    void load()
}

onMounted(load)
watch(() => props.ulid, () => {
    room.value = null
    problem.value = null
    void load()
})
</script>

<template>
    <div class="team-room">
        <p v-if="problem" class="problem">{{ problem }}</p>
        <p v-if="!room && !problem" class="muted-text">{{ t("Loading…") }}</p>
        <template v-if="room">
            <strong>{{ t("Team votes") }}</strong>
            <p class="muted-text">{{ t("The team chooses its own name, crest and independence. Anyone proposes; for a day everyone adds options, then for a day everyone votes. Most votes wins, even with one vote; a tie changes nothing. Independence: only the people of that shop vote, and if it wins they get their own V·Team (e.g. :name UK), while this team stays for everyone.", { name }) }}</p>
            <article v-for="referendum in room.referendums" :key="referendum.id" class="referendum">
                <strong>{{ voteTitle(referendum) }}</strong>
                <span class="muted-text">{{ phaseLine(referendum) }}<template v-if="referendum.proposer"> · {{ t("proposed by :name", { name: referendum.proposer }) }}</template></span>
                <button v-for="option in referendum.options" :key="option.id" type="button" class="option" :class="{ chosen: referendum.my_option_id === option.id || referendum.winning_option_id === option.id }" :disabled="!canVote(referendum) || votingOn === referendum.id" :aria-pressed="referendum.my_option_id === option.id" @click="vote(referendum, option)">
                    <TeamCrest v-if="referendum.kind === 'crest' && !option.is_keep" :name="name" :crest="option.crest" :logo="option.logo" :size="24" />
                    <span class="label">{{ optionLabel(referendum, option) }}</span>
                    <span v-if="referendum.my_option_id === option.id" class="mine">{{ t("Your vote") }}</span>
                    <span v-if="referendum.phase !== 'options'" class="muted-text">{{ option.votes }}</span>
                </button>
                <button v-if="referendum.can_add_option" type="button" class="button add" @click="proposal = { kind: referendum.kind, referendumId: referendum.id, organisation: null }"><Icon :icon="faPlus" /> {{ t("Add an option") }}</button>
                <p v-if="!referendum.may_vote && referendum.kind === 'independence' && referendum.phase !== 'decided'" class="muted-text">{{ t("Only people working at :organisation vote on this", { organisation: referendum.organisation ?? "" }) }}</p>
            </article>
            <p v-if="!room.referendums.length" class="muted-text">{{ t("No votes right now.") }}</p>
            <div class="proposals">
                <button v-if="room.can_propose.name" type="button" class="button" @click="proposal = { kind: 'name', referendumId: null, organisation: null }"><Icon :icon="faPlus" /> {{ t("Propose a name") }}</button>
                <button v-if="room.can_propose.crest" type="button" class="button" @click="proposal = { kind: 'crest', referendumId: null, organisation: null }"><Icon :icon="faPlus" /> {{ t("Propose a crest") }}</button>
                <button v-for="organisation in shopsThatMayLeave" :key="organisation.id" type="button" class="button" @click="proposal = { kind: 'independence', referendumId: null, organisation }"><Icon :icon="faPlus" /> {{ t("Propose independence for :organisation", { organisation: organisation.name }) }}</button>
            </div>
        </template>
        <TeamVoteDialog v-if="proposal" :kind="proposal.kind" :ulid="ulid" :team-name="name" :team-crest="team?.crest" :crest-icons="room?.crest_icons ?? []" :referendum-id="proposal.referendumId" :organisation="proposal.organisation" @close="proposal = null" @saved="saved" />
    </div>
</template>

<style scoped>
.team-room {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.team-room p {
    margin: 0;
}

.referendum {
    border: 1px solid var(--chat-line);
    border-radius: 8px;
    padding: 10px;
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.option {
    display: flex;
    gap: 8px;
    align-items: center;
    padding: 7px 10px;
    border: 1px solid var(--chat-line);
    border-radius: 6px;
    background: transparent;
    color: inherit;
    font-size: 14px;
    text-align: left;
}

.option:not(:disabled):hover {
    border-color: var(--desk-accent);
}

.option.chosen {
    border-color: var(--desk-accent);
    background: color-mix(in srgb, var(--desk-accent) 10%, var(--surface));
}

.label {
    flex: 1;
    min-width: 0;
}

.mine {
    font-size: 12px;
    font-weight: 700;
    color: var(--desk-accent);
}

.add {
    align-self: flex-start;
}

.proposals {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}
</style>
