import { t } from "../i18n"
import { reactive } from "vue"
import { loadPersonCard, type PersonCard } from "../api/verba"

const OPEN_DELAY_MS = 450
const CLOSE_DELAY_MS = 220
const CARD_TTL_MS = 2 * 60 * 1000

export const personHover = reactive({
    userId: null as number | null,
    anchor: null as DOMRect | null,
    card: null as PersonCard | null,
    isLoading: false,
    problem: null as string | null,
    profileUserId: null as number | null,
})

const cache = new Map<number, { card: PersonCard, loadedAt: number }>()
let openTimer: ReturnType<typeof setTimeout> | undefined
let closeTimer: ReturnType<typeof setTimeout> | undefined

export function hoverPerson(event: MouseEvent, userId: number | null | undefined, anchor?: HTMLElement | null) {
    if (!userId) {
        return
    }
    clearTimeout(closeTimer)
    clearTimeout(openTimer)
    const element = anchor ?? (event.currentTarget as HTMLElement | null)
    if (personHover.userId === userId) {
        return
    }
    openTimer = setTimeout(() => {
        if (element && document.contains(element)) {
            void showPerson(userId, element.getBoundingClientRect())
        }
    }, personHover.userId ? 80 : OPEN_DELAY_MS)
}

export function leavePerson() {
    clearTimeout(openTimer)
    clearTimeout(closeTimer)
    closeTimer = setTimeout(closePersonHover, CLOSE_DELAY_MS)
}

export function keepPersonHover() {
    clearTimeout(closeTimer)
}

export function closePersonHover() {
    clearTimeout(openTimer)
    clearTimeout(closeTimer)
    personHover.userId = null
    personHover.anchor = null
}

export function openProfile(userId: number) {
    closePersonHover()
    personHover.profileUserId = userId
}

async function showPerson(userId: number, anchor: DOMRect) {
    personHover.userId = userId
    personHover.anchor = anchor
    personHover.problem = null
    const cached = cache.get(userId)
    if (cached && Date.now() - cached.loadedAt < CARD_TTL_MS) {
        personHover.card = cached.card
        return
    }
    personHover.card = cached?.card ?? null
    personHover.isLoading = true
    try {
        const card = await loadPersonCard(userId)
        cache.set(userId, { card, loadedAt: Date.now() })
        if (personHover.userId === userId) {
            personHover.card = card
        }
    } catch {
        if (personHover.userId === userId) {
            personHover.problem = t("Could not load this profile.")
        }
    } finally {
        personHover.isLoading = false
    }
}
