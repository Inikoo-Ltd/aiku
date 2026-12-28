import { captureMessage } from "@sentry/browser"
import { hasJustWoken } from "./computerSleep"

const HOUR_MS = 3_600_000
const MOST_KINDS_AN_HOUR = 5
const LAST_WORDS = new Set(["channel", "files", "join", "leave", "live", "members", "messages", "people", "ping", "read", "search", "send", "slack-messages", "thread", "unread"])

const lastReported = new Map<string, number>()

function mayReport(kind: string) {
    const now = Date.now()
    for (const [reported, at] of lastReported) {
        if (now - at > HOUR_MS) {
            lastReported.delete(reported)
        }
    }
    if (lastReported.has(kind) || lastReported.size >= MOST_KINDS_AN_HOUR) {
        return false
    }
    lastReported.set(kind, now)
    return true
}

export async function reportTrouble(kind: string, tags: Record<string, string | number> = {}) {
    if (!(await hasJustWoken()) && mayReport(kind)) {
        captureMessage(kind, { level: "warning", fingerprint: [kind], tags })
    }
}

export function routeOf(path: string) {
    const [area = "", section = "", ...rest] = path.split("?")[0].split("/").filter(Boolean)
    const last = rest.at(-1)
    return [area, section, ...(last ? [LAST_WORDS.has(last) ? last : "…"] : [])].filter(Boolean).join("/")
}
