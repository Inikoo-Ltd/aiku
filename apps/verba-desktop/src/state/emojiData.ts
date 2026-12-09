export interface EmojiEntry {
    emoji: string
    name: string
    codes: string[]
    tags: string[]
    group: number
    order: number
}

export const EMOJI_GROUPS: { id: number, label: string }[] = [
    { id: 0, label: "Smileys and emotions" },
    { id: 1, label: "People and body" },
    { id: 3, label: "Animals and nature" },
    { id: 4, label: "Food and drink" },
    { id: 5, label: "Travel and places" },
    { id: 6, label: "Activities" },
    { id: 7, label: "Objects" },
    { id: 8, label: "Symbols" },
    { id: 9, label: "Flags" },
]

type CompactEmoji = { group?: number, hexcode: string, label: string, order?: number, tags?: string[], unicode: string }
type Shortcodes = Record<string, string | string[]>

let loading: Promise<EmojiEntry[]> | null = null
let loaded: EmojiEntry[] = []

export const loadedEmoji = () => loaded

export function preloadEmojiWhenIdle() {
    const start = () => void loadEmoji().catch(() => undefined)
    if ("requestIdleCallback" in window) {
        window.requestIdleCallback(start, { timeout: 5000 })
    } else {
        setTimeout(start, 2000)
    }
}

const asList = (value: string | string[] | undefined) => (Array.isArray(value) ? value : value ? [value] : [])

export function loadEmoji(): Promise<EmojiEntry[]> {
    loading ??= Promise.all([
        import("emojibase-data/en/compact.json"),
        import("emojibase-data/en/shortcodes/iamcal.json"),
        import("emojibase-data/en/shortcodes/github.json"),
    ]).then(([compact, slackCodes, githubCodes]) => {
        const entries = (compact.default as CompactEmoji[])
            .filter((entry) => entry.group !== undefined && entry.group !== 2)
            .map((entry) => ({
                emoji: entry.unicode,
                name: entry.label,
                codes: [...new Set([...asList((slackCodes.default as Shortcodes)[entry.hexcode]), ...asList((githubCodes.default as Shortcodes)[entry.hexcode])])],
                tags: entry.tags ?? [],
                group: entry.group ?? 8,
                order: entry.order ?? 0,
            }))
        loaded = entries.sort((first, second) => first.order - second.order)
        return loaded
    })
    return loading
}

export function findEmoji(entries: EmojiEntry[], query: string, limit = 8): EmojiEntry[] {
    const text = query.trim().toLowerCase().replace(/^:|:$/g, "")
    if (!text) {
        return []
    }
    const score = (entry: EmojiEntry) => {
        if (entry.codes.includes(text)) return 0
        if (entry.codes.some((code) => code.startsWith(text))) return 1
        if (entry.name.toLowerCase().startsWith(text)) return 2
        if (entry.codes.some((code) => code.includes(text))) return 3
        if (entry.name.toLowerCase().includes(text)) return 4
        if (entry.tags.some((tag) => tag.startsWith(text))) return 5
        return 9
    }
    return entries
        .map((entry) => ({ entry, rank: score(entry) }))
        .filter((candidate) => candidate.rank < 9)
        .sort((first, second) => first.rank - second.rank || first.entry.order - second.entry.order)
        .slice(0, limit)
        .map((candidate) => candidate.entry)
}

export function emojiForCode(entries: EmojiEntry[], code: string): string | null {
    const wanted = code.toLowerCase()
    return entries.find((entry) => entry.codes.includes(wanted))?.emoji ?? null
}
