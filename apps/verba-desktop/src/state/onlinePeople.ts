import { computed, reactive, ref } from "vue"
import type { Coworker } from "../api/types"
import { localStoreUser, readPreference, writePreference } from "./localStore"
import { isCoworkerOnline, verba } from "./verba"

const OPEN_KEY = "online.panel-open"

export const onlinePanel = reactive({ isOpen: false })

let loadedFor: number | null = null

export async function loadOnlinePanel() {
    const userId = localStoreUser()
    if (!userId || loadedFor === userId) {
        return
    }
    loadedFor = userId
    onlinePanel.isOpen = (await readPreference(OPEN_KEY)) === "1"
}

export function setOnlinePanelOpen(open: boolean) {
    onlinePanel.isOpen = open
    void writePreference(OPEN_KEY, open ? "1" : "0")
}

const now = ref(Date.now())
setInterval(() => (now.value = Date.now()), 30_000)

const isOnLeave = (coworker: Coworker, at: number) => !!coworker.leave_until && new Date(coworker.leave_until).getTime() > at

export const onlinePeople = computed(() => verba.coworkers.filter((coworker) => coworker.id !== verba.myId && !coworker.is_bot && isCoworkerOnline(coworker, now.value) && !isOnLeave(coworker, now.value)))

export interface OnlineGroup {
    key: string
    name: string | null
    people: Coworker[]
}

const byName = (one: string, other: string) => one.localeCompare(other, undefined, { sensitivity: "base" })

export function groupByOrganisation(people: Coworker[], query: string): OnlineGroup[] {
    const text = query.trim().toLowerCase()
    const groups = new Map<string, OnlineGroup>()
    for (const person of people) {
        const organisation = person.employer?.name ?? null
        if (text && !person.name.toLowerCase().includes(text) && !(organisation ?? "").toLowerCase().includes(text)) {
            continue
        }
        const key = person.employer ? `o${person.employer.id}` : "none"
        const group = groups.get(key) ?? { key, name: organisation, people: [] }
        group.people.push(person)
        groups.set(key, group)
    }
    const list = [...groups.values()]
    list.forEach((group) => group.people.sort((one, other) => byName(one.name, other.name)))
    return list.sort((one, other) => (one.name === null ? 1 : other.name === null ? -1 : byName(one.name, other.name)))
}
