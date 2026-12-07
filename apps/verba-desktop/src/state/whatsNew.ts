import { getVersion } from "@tauri-apps/api/app"
import { reactive } from "vue"
import entries from "../../whats-new.json"

export type WhatsNewTone = "accent" | "green" | "amber" | "sky" | "pink" | "red"

export type WhatsNewEntry = {
    version: string
    date: string
    title: string
    image: string | null
    sections: { heading: string, tone?: WhatsNewTone | null, items: { lead?: string | null, text?: string | null }[] }[]
}

const SEEN_KEY = "verba.whatsNew.seenVersion"

export const whatsNewEntries = entries as WhatsNewEntry[]

export const whatsNew = reactive({
    isOpen: false,
    showsAll: false,
    version: "",
})

export function openWhatsNew(showsAll = false) {
    whatsNew.showsAll = showsAll
    whatsNew.isOpen = true
}

export function closeWhatsNew() {
    whatsNew.isOpen = false
    if (whatsNew.version) {
        localStorage.setItem(SEEN_KEY, whatsNew.version)
    }
}

export async function showWhatsNewAfterUpdate() {
    whatsNew.version = await getVersion().catch(() => whatsNewEntries[0]?.version ?? "")
    const hasEntry = whatsNewEntries.some((entry) => entry.version === whatsNew.version)
    if (hasEntry && localStorage.getItem(SEEN_KEY) !== whatsNew.version) {
        openWhatsNew()
    }
}
