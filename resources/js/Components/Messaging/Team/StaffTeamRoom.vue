<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import StaffPresenceDot from "@/Components/Messaging/StaffPresenceDot.vue"
import StaffStatusEmoji from "@/Components/Messaging/StaffStatusEmoji.vue"
import { computed, nextTick, ref, watch } from "vue"
import axios from "axios"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faFlag, faInfoCircle, faPlus, faTimes, faVoteYea } from "@fal"
import { formatDistanceToNowStrict } from "date-fns"
import Image from "@/Common/Components/Image.vue"
import StaffProfileTrigger from "@/Components/Messaging/StaffProfileTrigger.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import StaffTeamCrest, { type StaffTeamCrestData } from "@/Components/Messaging/Team/StaffTeamCrest.vue"
import StaffTeamVoteOptionDialog, { type VoteKind } from "@/Components/Messaging/Team/StaffTeamVoteOptionDialog.vue"
import StaffTeamWelcomeDialog from "@/Components/Messaging/Team/StaffTeamWelcomeDialog.vue"
import type { SharedItem } from "@/Components/Messaging/FilesAndLinksPanel.vue"
import { ctrans } from "@/Composables/useTrans"
import { useVerbaRoom } from "@/Composables/useVerbaRoom"

type VoteOption = { id: number; is_keep: boolean; name: string | null; region: string | null; crest: StaffTeamCrestData; logo: object | null; votes: number }
type Vote = {
    id: number
    kind: VoteKind
    organisation: string | null
    proposer: string | null
    phase: "options" | "voting" | "counting" | "decided"
    proposals_close_at: string
    votes_close_at: string
    outcome: "won" | "tie" | "kept" | "no_votes" | "refused" | null
    winning_option_id: number | null
    may_vote: boolean
    can_add_option: boolean
    my_option_id: number | null
    options: VoteOption[]
}
type Room = {
    positions: string[]
    is_group_wide: boolean
    week: { messages: number; people: number }
    organisations: Array<{ id: number; name: string; member_ids: number[]; is_independent: boolean; can_propose_independence: boolean }>
    crest_icons: string[]
    can_propose: { name: boolean; crest: boolean }
    referendums: Vote[]
}
type Member = { id: number; name: string; avatar?: object | null }

const props = defineProps<{
    conversation: {
        ulid: string
        name: string | null
        participants: Member[]
        team: { region: string | null; crest: StaffTeamCrestData; logo: object | null }
    }
}>()

const FILES_SHOWN = 5

const { isRoomCollapsed, isMembersRequested, toggleRoom } = useVerbaRoom("team")

const room = ref<Room | null>(null)
const latestFiles = ref<SharedItem[]>([])
const hasLoadedFiles = ref(false)
const aside = ref<HTMLElement | null>(null)
const header = ref<HTMLElement | null>(null)
const membersSection = ref<HTMLElement | null>(null)
const voteError = ref<string | null>(null)
const votingOn = ref<number | null>(null)

const loadRoom = async () => {
    const ulid = props.conversation.ulid
    try {
        const { data } = await axios.get(route("grp.chat.staff.conversations.team-room", { staffConversation: ulid }))
        if (ulid === props.conversation.ulid) {
            room.value = data
        }
    } catch {
        room.value = null
    }
}

const loadFiles = async () => {
    const ulid = props.conversation.ulid
    try {
        const { data } = await axios.get(route("grp.chat.staff.conversations.files-links", { staffConversation: ulid }), { params: { kind: "all", sort: "newest" } })
        if (ulid === props.conversation.ulid) {
            latestFiles.value = data.items.slice(0, FILES_SHOWN)
        }
    } catch {
        latestFiles.value = []
    } finally {
        if (ulid === props.conversation.ulid) {
            hasLoadedFiles.value = true
        }
    }
}

watch(() => props.conversation.ulid, () => {
    isMembersRequested.value = false
    room.value = null
    latestFiles.value = []
    hasLoadedFiles.value = false
    loadRoom()
    loadFiles()
}, { immediate: true })

watch([isMembersRequested, room, hasLoadedFiles], async () => {
    if (!isMembersRequested.value || !room.value || !hasLoadedFiles.value) {
        return
    }
    isMembersRequested.value = false
    await nextTick()
    if (aside.value && header.value && membersSection.value) {
        aside.value.scrollTo({ top: aside.value.scrollTop + membersSection.value.getBoundingClientRect().top - header.value.getBoundingClientRect().bottom, behavior: "smooth" })
    }
})

const membersById = computed(() => new Map(props.conversation.participants.map((member) => [member.id, member])))
const sortedMembers = (ids: number[]): Member[] => ids
    .map((id) => membersById.value.get(id))
    .filter((member): member is Member => !!member)
    .sort((a, b) => a.name.localeCompare(b.name))
const membersByOrganisation = computed(() => {
    const organisations = room.value?.organisations ?? []
    const organisationsOf = new Map<number, string[]>()
    for (const organisation of organisations) {
        for (const id of organisation.member_ids) {
            organisationsOf.set(id, [...(organisationsOf.get(id) ?? []), organisation.name])
        }
    }
    const inOnly = (organisationName: string) => (id: number) => organisationsOf.get(id)?.length === 1 && organisationsOf.get(id)?.[0] === organisationName
    const groups = organisations.map((organisation) => ({ ...organisation, members: sortedMembers(organisation.member_ids.filter(inOnly(organisation.name))) }))
    const everyone = props.conversation.participants.map((member) => member.id)
    const several = sortedMembers(everyone.filter((id) => (organisationsOf.get(id)?.length ?? 0) > 1))
    const others = sortedMembers(everyone.filter((id) => !organisationsOf.has(id)))
    const extra = (id: number, name: string, members: Member[]) => ({ id, name, member_ids: [] as number[], is_independent: false, can_propose_independence: false, members })
    return [
        ...groups.filter((group) => group.members.length || group.can_propose_independence || group.is_independent),
        ...(several.length ? [extra(-1, ctrans("Multi-organisation"), several)] : []),
        ...(others.length ? [extra(0, ctrans("Group"), others)] : []),
    ]
})

const dialog = ref<{ visible: boolean; kind: VoteKind; referendumId: number | null; organisation: { id: number; name: string } | null }>({ visible: false, kind: "name", referendumId: null, organisation: null })
const openDialog = (kind: VoteKind, referendumId: number | null = null, organisation: { id: number; name: string } | null = null) => {
    dialog.value = { visible: true, kind, referendumId, organisation }
}

const canVote = (referendum: Vote) => referendum.phase === "voting" && referendum.may_vote

const vote = async (referendum: Vote, option: VoteOption) => {
    if (!canVote(referendum)) {
        return
    }
    voteError.value = null
    votingOn.value = referendum.id
    try {
        await axios.post(route("grp.chat.staff.team-votes.vote", referendum.id), { option_id: option.id })
        await loadRoom()
    } catch {
        voteError.value = ctrans("Your vote could not be saved, try again")
    } finally {
        votingOn.value = null
    }
}

const voteTitle = (referendum: Vote) => referendum.kind === "name"
    ? ctrans("New name")
    : referendum.kind === "crest" ? ctrans("New crest") : ctrans("Independence of :organisation", { organisation: referendum.organisation ?? "" })

const phaseLine = (referendum: Vote) => {
    if (referendum.phase === "options") {
        return ctrans("Adding options, voting starts in :time", { time: formatDistanceToNowStrict(new Date(referendum.proposals_close_at)) })
    }
    if (referendum.phase === "voting") {
        return ctrans("Voting, closes in :time", { time: formatDistanceToNowStrict(new Date(referendum.votes_close_at)) })
    }
    if (referendum.phase === "counting") {
        return ctrans("Counting the votes")
    }
    return {
        won: ctrans("Decided"),
        tie: ctrans("A tie: nothing changes"),
        kept: ctrans("Kept as it is"),
        no_votes: ctrans("Nobody voted: nothing changes"),
        refused: ctrans("Won, but could not be applied"),
    }[referendum.outcome ?? "no_votes"]
}

const optionLabel = (referendum: Vote, option: VoteOption) => {
    if (option.is_keep) {
        return referendum.kind === "independence" ? ctrans("Stay together") : ctrans("Keep as it is")
    }
    if (referendum.kind === "crest") {
        return ctrans("This crest")
    }
    if (referendum.kind === "independence") {
        return ctrans("Go independent as :name", { name: `${props.conversation.name ?? ""} ${option.region ?? ""}`.trim() })
    }
    return option.name ?? ""
}

const titleOf = (item: SharedItem) => item.file?.name ?? item.media?.name ?? item.link?.text ?? ""
const hrefOf = (item: SharedItem) => item.link?.url ?? item.file?.url ?? item.file?.external_url ?? item.media?.image?.original ?? item.media?.gif_url ?? undefined
const iconOf = (item: SharedItem) => item.kind === "link" ? "fal fa-link" : item.kind === "media" ? "fal fa-image" : "fal fa-file"
</script>

<template>
    <div class="hidden shrink-0 lg:flex">
        <aside ref="aside" v-show="!isRoomCollapsed" class="flex w-72 flex-col overflow-y-auto border-l border-gray-200 bg-white text-sm [scrollbar-color:var(--vx-heat-2,#907390)_transparent] [scrollbar-width:thin]" :aria-label="ctrans('Team room')">
            <div ref="header" class="sticky top-0 z-10 order-[-2] flex shrink-0 flex-col items-center gap-2 border-b bg-white border-gray-100 px-4 py-5 text-center">
                <button
                    type="button"
                    class="absolute right-2 top-2 flex h-8 w-8 items-center justify-center rounded-md text-gray-500 transition duration-200 hover:bg-gray-100 hover:text-gray-800"
                    :aria-label="ctrans('Close the team room')"
                    v-tooltip="ctrans('Close the team room')"
                    @click="toggleRoom">
                    <FontAwesomeIcon :icon="faTimes" fixed-width aria-hidden="true" />
                </button>
                <StaffTeamCrest :name="conversation.name" :crest="conversation.team.crest" :logo="conversation.team.logo" :region="conversation.team.region" :size="64" />
                <div class="font-semibold text-gray-900">{{ conversation.name }}</div>
                <div v-if="room" class="text-xs text-gray-500">{{ room.is_group_wide ? ctrans("Group-wide") : room.organisations.map((organisation) => organisation.name).join(", ") }}</div>
            </div>

            <div v-if="!room" class="flex justify-center py-6"><LoadingIcon /></div>
            <template v-else>
                <section class="border-gray-100 px-4 py-3" :class="room.referendums.length ? 'order-[-1] border-b' : 'order-last border-t'">
                    <h3 class="mb-1.5 flex items-center gap-1 text-xs font-semibold uppercase tracking-wide text-gray-500">
                        {{ ctrans("Team votes") }}
                        <FontAwesomeIcon
                            :icon="faInfoCircle"
                            class="cursor-help normal-case text-gray-400"
                            fixed-width
                            tabindex="0"
                            :aria-label="ctrans('How team votes work')"
                            v-tooltip="ctrans('The team chooses its own name, crest and independence. Anyone proposes; for a day everyone adds options, then for a day everyone votes. Most votes wins, even with one vote; a tie changes nothing. Independence: only the people of that shop vote, and if it wins they get their own V·Team (e.g. :name UK), while this team stays for everyone.', { name: conversation.name ?? '' })" />
                    </h3>
                    <p v-if="!room.referendums.length" class="mb-2 text-xs text-gray-400">{{ ctrans("The team decides its name, crest and independence by vote.") }}</p>

                    <div v-for="referendum in room.referendums" :key="referendum.id" class="mb-3 rounded-lg border border-gray-200 p-2.5">
                        <div class="flex items-center gap-1.5 font-medium text-gray-800">
                            <FontAwesomeIcon :icon="faVoteYea" class="text-gray-400" fixed-width aria-hidden="true" />
                            {{ voteTitle(referendum) }}
                        </div>
                        <div class="mb-2 text-xs text-gray-500">
                            {{ phaseLine(referendum) }}<span v-if="referendum.proposer"> · {{ ctrans("proposed by :name", { name: referendum.proposer }) }}</span>
                        </div>

                        <button
                            v-for="option in referendum.options"
                            :key="option.id"
                            type="button"
                            class="mb-1 flex w-full items-center gap-2 rounded-md border px-2 py-1.5 text-left disabled:cursor-default"
                            :class="[
                                referendum.my_option_id === option.id || referendum.winning_option_id === option.id ? 'border-[var(--app-accent)] bg-[var(--app-accent-soft)]' : 'border-gray-100',
                                canVote(referendum) ? 'hover:border-[var(--app-accent-muted)]' : '',
                            ]"
                            :disabled="!canVote(referendum) || votingOn === referendum.id"
                            :aria-pressed="referendum.my_option_id === option.id"
                            @click="vote(referendum, option)">
                            <StaffTeamCrest v-if="referendum.kind === 'crest' && !option.is_keep" :name="conversation.name" :crest="option.crest" :logo="option.logo" :size="24" />
                            <span class="min-w-0 flex-1 truncate" :class="option.is_keep ? 'text-gray-500' : 'text-gray-800'">{{ optionLabel(referendum, option) }}</span>
                            <FontAwesomeIcon v-if="referendum.my_option_id === option.id" :icon="faCheck" class="text-[var(--app-accent)]" fixed-width :aria-label="ctrans('Your vote')" />
                            <span v-if="referendum.phase !== 'options'" class="shrink-0 text-xs tabular-nums text-gray-500">{{ option.votes }}</span>
                        </button>

                        <Button v-if="referendum.can_add_option" type="tertiary" size="xs" class="mt-1" :label="ctrans('Add an option')" @click="openDialog(referendum.kind, referendum.id)">
                            <template #icon>
                                <FontAwesomeIcon :icon="faPlus" class="text-green-600" fixed-width aria-hidden="true" />
                            </template>
                        </Button>
                        <p v-if="!referendum.may_vote && referendum.kind === 'independence' && referendum.phase !== 'decided'" class="mt-1 text-xs text-gray-400">
                            {{ ctrans("Only people working at :organisation vote on this", { organisation: referendum.organisation ?? "" }) }}
                        </p>
                    </div>
                    <p v-if="voteError" class="mb-2 text-xs text-red-600" role="alert">{{ voteError }}</p>

                    <div class="flex flex-wrap gap-1.5">
                        <Button v-if="room.can_propose.name" type="tertiary" size="xs" :label="ctrans('Propose a name')" @click="openDialog('name')">
                            <template #icon>
                                <FontAwesomeIcon :icon="faPlus" class="text-green-600" fixed-width aria-hidden="true" />
                            </template>
                        </Button>
                        <Button v-if="room.can_propose.crest" type="tertiary" size="xs" :label="ctrans('Propose a crest')" @click="openDialog('crest')">
                            <template #icon>
                                <FontAwesomeIcon :icon="faPlus" class="text-green-600" fixed-width aria-hidden="true" />
                            </template>
                        </Button>
                    </div>
                </section>

                <section class="border-b border-gray-100 px-4 py-3">
                    <h3 class="mb-1.5 text-xs font-semibold uppercase tracking-wide text-gray-500">{{ ctrans("This week") }}</h3>
                    <p v-if="!room.week.messages" class="text-gray-400">{{ ctrans("No messages yet") }}</p>
                    <p v-else class="text-gray-700">
                        {{ room.week.messages === 1 ? ctrans("1 message") : ctrans(":count messages", { count: room.week.messages }) }}
                        {{ room.week.people === 1 ? ctrans("from 1 person") : ctrans("from :count people", { count: room.week.people }) }}
                    </p>
                </section>

                <section class="border-b border-gray-100 px-4 py-3">
                    <h3 class="mb-1.5 text-xs font-semibold uppercase tracking-wide text-gray-500">{{ ctrans("Who is in") }}</h3>
                    <div class="flex flex-wrap gap-1">
                        <span v-for="position in room.positions" :key="position" class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-700">{{ position }}</span>
                    </div>
                </section>

                <section class="border-b border-gray-100 px-4 py-3">
                    <h3 class="mb-1.5 text-xs font-semibold uppercase tracking-wide text-gray-500">{{ ctrans("Latest files") }}</h3>
                    <p v-if="!latestFiles.length" class="text-xs text-gray-400">{{ ctrans("Nothing shared yet") }}</p>
                    <a v-for="item in latestFiles" :key="item.key" :href="hrefOf(item)" target="_blank" rel="noopener" class="flex items-center gap-2 rounded px-1 py-1 text-gray-700 hover:bg-gray-50">
                        <FontAwesomeIcon :icon="iconOf(item)" class="text-gray-400" fixed-width aria-hidden="true" />
                        <span class="min-w-0 flex-1 truncate">{{ titleOf(item) }}</span>
                        <span v-if="item.sent_at" class="shrink-0 text-xs text-gray-400">{{ formatDistanceToNowStrict(new Date(item.sent_at)) }}</span>
                    </a>
                </section>

                <section ref="membersSection" class="px-4 py-3">
                    <h3 class="mb-1.5 text-xs font-semibold uppercase tracking-wide text-gray-500">{{ ctrans("Members (:count)", { count: conversation.participants.length }) }}</h3>
                    <div v-for="organisation in membersByOrganisation" :key="organisation.id" class="mb-3">
                        <div class="group mb-0.5 flex items-center gap-1.5 text-xs font-medium text-gray-600">
                            <span class="min-w-0 flex-1 truncate">{{ organisation.name }}</span>
                            <span v-if="organisation.is_independent" class="rounded bg-gray-100 px-1 text-[10px] text-gray-500">{{ ctrans("Independent") }}</span>
                            <button
                                v-if="organisation.can_propose_independence"
                                type="button"
                                class="flex shrink-0 items-center gap-1 rounded border border-gray-200 px-1.5 py-0.5 text-[11px] text-gray-600 opacity-0 transition-opacity hover:bg-gray-50 focus-visible:opacity-100 group-hover:opacity-100"
                                v-tooltip="ctrans('Propose that :organisation goes independent', { organisation: organisation.name })"
                                @click="openDialog('independence', null, { id: organisation.id, name: organisation.name })">
                                <FontAwesomeIcon :icon="faFlag" fixed-width aria-hidden="true" />
                                {{ ctrans("Independence") }}
                            </button>
                            <span class="text-gray-400" v-tooltip="organisation.member_ids.length > organisation.members.length ? ctrans(':count people in all, counting those in several organisations', { count: organisation.member_ids.length }) : undefined">{{ organisation.member_ids.length || organisation.members.length }}</span>
                        </div>
                        <StaffProfileTrigger v-for="member in organisation.members" :key="member.id" :user-id="member.id" class="w-full">
                            <span class="flex w-full items-center gap-2 rounded py-1 hover:bg-gray-50" tabindex="0">
                                <span class="h-6 w-6 shrink-0 overflow-hidden rounded-full bg-gray-200">
                                    <Image v-if="member.avatar" :src="member.avatar" :alt="member.name" image-cover />
                                    <span v-else class="flex h-full items-center justify-center text-[10px] text-gray-600">{{ member.name[0] }}</span>
                                </span>
                                <StaffPresenceDot :user-id="member.id" />
                                <span class="truncate text-gray-800">{{ member.name }}</span>
                                <StaffStatusEmoji :user-id="member.id" />
                            </span>
                        </StaffProfileTrigger>
                    </div>
                </section>
            </template>
        </aside>

        <StaffTeamWelcomeDialog :name="conversation.name" :crest="conversation.team.crest" :logo="conversation.team.logo" :region="conversation.team.region" />
        <StaffTeamVoteOptionDialog
            v-if="room"
            v-model:visible="dialog.visible"
            :kind="dialog.kind"
            :referendum-id="dialog.referendumId"
            :organisation="dialog.organisation"
            :team-ulid="conversation.ulid"
            :team-name="conversation.name"
            :team-crest="conversation.team.crest"
            :crest-icons="room.crest_icons"
            @saved="loadRoom" />
    </div>
</template>
