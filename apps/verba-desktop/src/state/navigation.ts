import { phrase, t } from "../i18n"
import { computed, reactive, watch } from "vue"
import { allDesks, conversationTitle, deskTitle, directDeskIds, isChatSection, isOpsConversation, isSameTarget, openTarget, verba, verbaDmForDesk, type ChatTarget, type Section } from "./verba"

export interface Place {
    section: Section
    target: ChatTarget | null
}

const SECTION_LABELS: Record<Section, string> = {
    home: phrase("Home"),
    verbs: phrase("Verbs"),
    ops: "V·Ops",
    desks: "V·Desks",
    alerts: phrase("Alerts"),
    activity: phrase("Activity"),
    search: phrase("Search Verba"),
    calls: phrase("Calls"),
    settings: phrase("Settings"),
}

const MAX_PLACES = 50
const MAX_RECENT = 12

const trail = reactive({
    places: [] as Place[],
    index: -1,
    isMoving: false,
})

const samePlace = (first: Place, second: Place) =>
    first.section === second.section && (isChatSection(first.section) ? isSameTarget(first.target, second.target) || (!first.target && !second.target) : true)

function asShown(place: Place): Place {
    const target = place.target
    if (!target || !isChatSection(place.section)) {
        return place
    }
    if (target.kind === "slack") {
        if (!directDeskIds.value.has(target.id)) {
            return { section: "desks", target }
        }
        const pairedChat = verbaDmForDesk(target.id)
        return { section: "verbs", target: pairedChat ? { kind: "verba", ulid: pairedChat.ulid } : target }
    }
    const conversation = verba.conversations.find((candidate) => candidate.ulid === target.ulid)
    if (!conversation) {
        return place
    }
    const section: Section = conversation.is_alerts_feed ? "alerts" : conversation.team ? place.section === "desks" ? "desks" : "verbs" : isOpsConversation(conversation) ? "ops" : "verbs"
    return { section, target }
}

const samePlaceShown = (first: Place, second: Place) =>
    isChatSection(first.section) && isChatSection(second.section) && first.target && second.target ? isSameTarget(first.target, second.target) : samePlace(first, second)

function currentPlace(): Place {
    return asShown({ section: verba.section, target: isChatSection(verba.section) ? verba.active : null })
}

watch(
    () => [verba.section, verba.active] as const,
    () => {
        if (trail.isMoving) {
            return
        }
        const place = currentPlace()
        if (isChatSection(place.section) && !place.target) {
            return
        }
        const here = trail.places[trail.index]
        if (here && samePlace(here, place)) {
            return
        }
        trail.places = [...trail.places.slice(0, trail.index + 1), place].slice(-MAX_PLACES)
        trail.index = trail.places.length - 1
    },
    { deep: true },
)

export const canGoBack = computed(() => trail.index > 0)
export const canGoForward = computed(() => trail.index < trail.places.length - 1)

async function goTo(index: number) {
    const place = trail.places[index]
    if (!place) {
        return
    }
    trail.isMoving = true
    trail.index = index
    try {
        verba.section = place.section
        if (place.target) {
            await openTarget(place.target)
        }
    } finally {
        setTimeout(() => (trail.isMoving = false), 0)
    }
}

export const goBack = () => (canGoBack.value ? goTo(trail.index - 1) : undefined)
export const goForward = () => (canGoForward.value ? goTo(trail.index + 1) : undefined)

export function labelOf(place: Place): string {
    const target = place.target
    if (target?.kind === "verba") {
        const conversation = verba.conversations.find((candidate) => candidate.ulid === target.ulid)
        return conversation ? conversationTitle(conversation) : t("Chat")
    }
    if (target?.kind === "slack") {
        const desk = allDesks.value.find((candidate) => candidate.id === target.id)
        return desk ? deskTitle(desk) : "V·Desk"
    }
    return t(SECTION_LABELS[place.section])
}

export const recentPlaces = computed(() => {
    const seen: Place[] = []
    for (let index = trail.places.length - 1; index >= 0 && seen.length < MAX_RECENT; index--) {
        const place = asShown(trail.places[index])
        if (!seen.some((other) => samePlaceShown(other, place))) {
            seen.push(place)
        }
    }
    return seen.map((place) => ({ place, label: labelOf(place), section: t(SECTION_LABELS[place.section]) }))
})

export async function revisit(place: Place) {
    trail.isMoving = false
    verba.section = place.section
    if (place.target) {
        await openTarget(place.target)
    }
}
