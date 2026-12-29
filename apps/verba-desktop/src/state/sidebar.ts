import { t } from "../i18n"
import { computed } from "vue"
import type { ChatCategorySection, Conversation, SlackDesk } from "../api/types"
import { hasDraftIn } from "./drafts"
import { avatarColourFor, initialsOf } from "./messageText"
import {
    allDesks,
    badgeOf,
    badgeOfDesk,
    isDeskMuted,
    categoriesIn,
    categoryOf,
    isNamedDesk,
    isQuiet,
    isSameTarget,
    isQuietDesk,
    listedDesks,
    conversationTitle,
    coworkerById,
    deskTitle,
    directDeskIds,
    directDeskOf,
    isOnline,
    isOpsConversation,
    isStarred,
    otherParticipant,
    verba,
    verbaDmForDesk,
    type ChatTarget,
} from "./verba"

export interface SidebarRow {
    key: string
    target: ChatTarget
    title: string
    mark: string
    markColour: string | null
    colourId: number
    avatarUrl: string | null
    unread: number
    hasNew?: boolean
    hasFaintNew?: boolean
    isQuietDesk?: boolean
    hasMention: boolean
    hasDraft?: boolean
    isMuted: boolean
    isOnline: boolean | null
    isQuiet?: boolean
    lastAt: string
    conversation: Conversation | null
    listedDesk?: SlackDesk | null
}

export interface SidebarSection {
    key: string
    title: string
    rows: SidebarRow[]
    startsClosed?: boolean
    categoryId?: string
    sectionOf?: ChatCategorySection
}

export function conversationRow(conversation: Conversation): SidebarRow {
    const other = conversation.type === "dm" ? otherParticipant(conversation) : undefined
    const title = conversationTitle(conversation)
    const pairedDesk = directDeskOf(conversation)
    return {
        key: `dm-${conversation.ulid}`,
        target: { kind: "verba", ulid: conversation.ulid },
        title,
        mark: conversation.is_alerts_feed ? "siren" : conversation.team ? "team" : isOpsConversation(conversation) ? "#" : other ? initialsOf(title) : String(conversation.participants.length),
        markColour: other ? avatarColourFor(other.id) : conversation.image?.original ? avatarColourFor(0) : null,
        colourId: other?.id ?? 0,
        avatarUrl: other?.avatar?.original ?? (other ? verba.avatars[String(other.id)]?.original ?? null : conversation.image?.original ?? null),
        unread: conversation.is_muted ? 0 : badgeOf(conversation) + (pairedDesk?.unread_count ?? 0),
        hasNew: conversation.unread_count + (pairedDesk?.unread_count ?? 0) > 0,
        hasMention: conversation.has_mention,
        hasDraft: hasDraftIn(conversation.ulid) || (!!pairedDesk && hasDraftIn(`slack-${pairedDesk.id}`) && verbaDmForDesk(pairedDesk.id)?.ulid === conversation.ulid),
        isMuted: conversation.is_muted,
        isOnline: other ? isOnline(other.id) : null,
        isQuiet: !!other && isQuiet(other.id),
        lastAt: [conversation.last_message_at ?? "", pairedDesk?.last_message_at ?? ""].sort().at(-1) ?? "",
        conversation,
    }
}

const privateDeskIds = computed(() => new Set((verba.desks?.slack_private_channels ?? []).map((desk) => desk.id)))

const isFollowed = (desk: SlackDesk) => privateDeskIds.value.has(desk.id) || isStarred({ kind: "slack", id: desk.id })

const isPlacedByHand = (target: ChatTarget) => isStarred(target) || !!categoryOf(target)

const isListed = (desk: SlackDesk) => (desk.in_list !== false && !desk.is_closed) || ((desk.unread_count > 0 || desk.unread_mentions > 0) && !isQuietDesk(desk)) || (!desk.is_hidden && isPlacedByHand({ kind: "slack", id: desk.id })) || isSameTarget(verba.active, { kind: "slack", id: desk.id })

function deskRow(desk: SlackDesk): SidebarRow {
    const isDirect = directDeskIds.value.has(desk.id)
    const coworker = isDirect ? coworkerById(desk.other_user_id) : undefined
    const title = deskTitle(desk)
    return {
        key: `slack-${desk.id}`,
        target: { kind: "slack", id: desk.id },
        title,
        mark: desk.is_notes ? "notes" : isDirect ? initialsOf(title) : desk.is_private ? "lock" : "#",
        markColour: isDirect && !desk.is_notes ? avatarColourFor(desk.other_user_id ?? desk.id) : null,
        colourId: desk.other_user_id ?? desk.id,
        avatarUrl: coworker?.avatar?.original ?? null,
        unread: badgeOfDesk(desk),
        hasMention: !isDeskMuted(desk) && desk.unread_mentions > 0,
        hasDraft: hasDraftIn(`slack-${desk.id}`),
        hasNew: desk.unread_count > 0 && !isQuietDesk(desk),
        isQuietDesk: isQuietDesk(desk),
        hasFaintNew: !isDirect && !isFollowed(desk) && !isQuietDesk(desk) && desk.unread_count > 0 && desk.unread_mentions === 0,
        isMuted: isDeskMuted(desk),
        isOnline: isDirect && !desk.is_notes ? isOnline(desk.other_user_id) : null,
        isQuiet: isDirect && isQuiet(desk.other_user_id),
        lastAt: desk.last_message_at ?? "",
        conversation: null,
    }
}

function listedRow(desk: SlackDesk): SidebarRow {
    return {
        key: `listed-${desk.id}`,
        target: { kind: "slack", id: desk.id },
        title: desk.name || "channel",
        mark: "lock",
        markColour: null,
        colourId: desk.id,
        avatarUrl: null,
        unread: 0,
        hasMention: false,
        isMuted: false,
        isOnline: null,
        lastAt: "",
        conversation: null,
        listedDesk: desk,
    }
}

const byNewest = (first: SidebarRow, second: SidebarRow) => second.lastAt.localeCompare(first.lastAt)
const byTitle = (first: SidebarRow, second: SidebarRow) => first.title.localeCompare(second.title)

function inCategories(part: ChatCategorySection, candidates: SidebarRow[], order: (first: SidebarRow, second: SidebarRow) => number) {
    const isFiltering = !!verba.filter.trim()
    const placed = new Set<string>()
    const sections: SidebarSection[] = categoriesIn(part).map((category) => {
        const rows = candidates.filter((row) => category.items.includes(row.key))
        rows.forEach((row) => placed.add(row.key))
        return { key: `category-${category.id}`, title: category.name, rows: rows.filter(matchesFilter).sort(order), categoryId: category.id, sectionOf: part }
    }).filter((section) => !isFiltering || section.rows.length > 0)
    return { sections, isPlaced: (row: SidebarRow) => placed.has(row.key) }
}

const isShown = (section: SidebarSection) => section.rows.length > 0 || !!section.categoryId

function matchesFilter(row: SidebarRow) {
    const filter = verba.filter.trim().toLowerCase()
    return !filter || row.title.toLowerCase().includes(filter)
}

export const sidebarSections = computed<SidebarSection[]>(() => {
    const keep = (rows: SidebarRow[]) => rows.filter(matchesFilter)
    const verbaRows = verba.conversations.map(conversationRow)

    if (verba.section === "alerts") {
        return []
    }

    if (verba.section === "ops") {
        const opsRows = verbaRows.filter((row) => row.conversation && !row.conversation.is_alerts_feed && isOpsConversation(row.conversation))
        const opsUnstarred = opsRows.filter((row) => !isStarred(row.target))
        const opsCategories = inCategories("ops", opsUnstarred, byNewest)
        return [
            { key: "ops-starred", title: t("Starred"), rows: keep(opsRows.filter((row) => isStarred(row.target))) },
            ...opsCategories.sections,
            { key: "ops-chats", title: t("Chats about work"), rows: keep(opsUnstarred.filter((row) => !opsCategories.isPlaced(row)).sort(byNewest)) },
        ].filter(isShown)
    }

    if (verba.section === "desks") {
        const deskRows = allDesks.value.filter((desk) => !directDeskIds.value.has(desk.id)).filter(isListed).map(deskRow)
        const open = deskRows.filter((row) => isPlacedByHand(row.target) || !allDesks.value.find((desk) => desk.id === (row.target as { id: number }).id)?.is_archived)
        const archived = deskRows.filter((row) => !open.includes(row))
        const privateIds = new Set((verba.desks?.slack_private_channels ?? []).map((desk) => desk.id))
        const teamRows = verbaRows.filter((row) => row.conversation?.team && !row.conversation.team.is_archived && !row.conversation.is_alerts_feed)
        const ownRows = verbaRows.filter((row) => row.conversation && !row.conversation.team && isNamedDesk(row.conversation))
        const openAndOwn = [...open, ...ownRows]
        const joinedIds = new Set((verba.desks?.slack_channels ?? []).filter((desk) => desk.is_joined).map((desk) => desk.id))
        const isJoined = (row: SidebarRow) => row.target.kind !== "slack" || joinedIds.has(row.target.id)
        const isPrivate = (row: SidebarRow) => (row.target.kind === "slack" ? privateIds.has(row.target.id) : !row.conversation?.is_open)
        const openUnstarred = openAndOwn.filter((row) => !isStarred(row.target))
        const deskCategories = inCategories("desks", openUnstarred, byTitle)
        const uncategorised = openUnstarred.filter((row) => !deskCategories.isPlaced(row))
        return [
            { key: "desks-teams", title: t("V·Teams"), rows: keep(teamRows.sort(byTitle)) },
            { key: "desks-starred", title: t("Starred"), rows: keep(openAndOwn.filter((row) => isStarred(row.target)).sort(byTitle)) },
            ...deskCategories.sections,
            { key: "desks-joined", title: t("Joined channels"), rows: keep(uncategorised.filter((row) => !isPrivate(row) && isJoined(row)).sort(byTitle)) },
            { key: "desks-general", title: t("Public channels"), rows: keep(uncategorised.filter((row) => !isPrivate(row) && !isJoined(row)).sort(byTitle)) },
            { key: "desks-private", title: t("Private channels"), rows: keep(uncategorised.filter(isPrivate).sort(byTitle)) },
            { key: "desks-listed", title: t("Other private channels"), rows: keep(listedDesks.value.map(listedRow).sort(byTitle)) },
            { key: "desks-archived", title: t("Archived (:count)", { count: archived.length }), rows: keep(archived.sort(byTitle)), startsClosed: true },
        ].filter(isShown)
    }

    const chatRows = verbaRows.filter((row) => row.conversation && !row.conversation.is_alerts_feed && !isOpsConversation(row.conversation) && !isNamedDesk(row.conversation))
    const pairedDeskIds = new Set(verba.conversations.map((conversation) => directDeskOf(conversation)?.id).filter((id): id is number => id !== undefined))
    const directDeskRows = allDesks.value.filter((desk) => directDeskIds.value.has(desk.id) && !pairedDeskIds.has(desk.id)).filter(isListed).map(deskRow)
    const notesRows = directDeskRows.filter((row) => row.mark === "notes")
    const everyRow = [...chatRows, ...directDeskRows.filter((row) => row.mark !== "notes")]
    const unstarredAll = everyRow.filter((row) => !isStarred(row.target))
    const verbCategories = inCategories("verbs", unstarredAll, byNewest)
    const unstarred = unstarredAll.filter((row) => !verbCategories.isPlaced(row))
    return [
        { key: "notes", title: "", rows: keep(notesRows) },
        { key: "starred", title: t("Starred"), rows: keep(everyRow.filter((row) => isStarred(row.target)).sort(byNewest)) },
        ...verbCategories.sections,
        { key: "groups", title: t("Group chats"), rows: keep(unstarred.filter((row) => !!row.conversation && row.conversation.type !== "dm").sort(byNewest)) },
        { key: "verbs", title: t("Verbs"), rows: keep(unstarred.filter((row) => row.target.kind === "slack" || row.conversation?.type === "dm").sort(byNewest)) },
    ].filter(isShown)
})

export const orderedRows = computed(() => sidebarSections.value.filter((section) => !section.startsClosed).flatMap((section) => section.rows))

export const unreadDeskCount = computed(() => allDesks.value.filter((desk) => !directDeskIds.value.has(desk.id) && !desk.is_archived && !isDeskMuted(desk) && desk.unread_count > 0 && isFollowed(desk)).length + verba.conversations.filter((conversation) => isNamedDesk(conversation) && !conversation.is_muted && !conversation.my_left_at && conversation.unread_count > 0).length)

export const unreadBySection = computed(() => {
    const counts: Record<"verbs" | "ops" | "desks", number> = { verbs: 0, ops: 0, desks: 0 }
    verba.conversations.forEach((conversation) => {
        if (!conversation.is_alerts_feed) {
            counts[isOpsConversation(conversation) ? "ops" : isNamedDesk(conversation) ? "desks" : "verbs"] += badgeOf(conversation)
        }
    })
    allDesks.value.forEach((desk) => {
        counts[directDeskIds.value.has(desk.id) ? "verbs" : "desks"] += badgeOfDesk(desk)
    })
    return counts
})

export const peopleWithDraft = computed(() => new Set([
    ...verba.conversations.filter((conversation) => conversation.type === "dm" && !isOpsConversation(conversation) && hasDraftIn(conversation.ulid)).map((conversation) => otherParticipant(conversation)?.id),
    ...(verba.desks?.slack_direct_channels ?? []).filter((desk) => hasDraftIn(`slack-${desk.id}`)).map((desk) => desk.other_user_id),
]))

export const alertsFeed = computed(() => verba.conversations.find((conversation) => conversation.is_alerts_feed) ?? null)
