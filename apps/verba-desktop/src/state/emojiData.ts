import { customNameOf } from "./customEmoji"
import { prefillGlyphs } from "./emojiAtlas"

export interface EmojiEntry {
    emoji: string
    name: string
    codes: string[]
    slackName: string | null
    tags: string[]
    group: number
    order: number
    skins: string[]
}

export const EMOJI_GROUPS: { id: number, label: string, icon: string }[] = [
    { id: 0, label: "Smileys and emotions", icon: "😀" },
    { id: 1, label: "People and body", icon: "👋" },
    { id: 3, label: "Animals and nature", icon: "🐻" },
    { id: 4, label: "Food and drink", icon: "🍔" },
    { id: 5, label: "Travel and places", icon: "✈️" },
    { id: 6, label: "Activities", icon: "⚽" },
    { id: 7, label: "Objects", icon: "💡" },
    { id: 8, label: "Symbols", icon: "🔣" },
    { id: 9, label: "Flags", icon: "🏁" },
]

const TONE_MODIFIERS = ["1F3FB", "1F3FC", "1F3FD", "1F3FE", "1F3FF"]

type CompactSkin = { hexcode: string, unicode: string }
type CompactEmoji = { group?: number, hexcode: string, label: string, order?: number, tags?: string[], unicode: string, skins?: CompactSkin[] }
type Shortcodes = Record<string, string | string[]>

let loading: Promise<EmojiEntry[]> | null = null
let loaded: EmojiEntry[] = []
const byEmoji = new Map<string, { entry: EmojiEntry, tone: number }>()

export const loadedEmoji = () => loaded

export function preloadEmojiWhenIdle() {
    const start = () => void loadEmoji().then((entries) => prefillGlyphs(entries.map((entry) => entry.emoji))).catch(() => undefined)
    if ("requestIdleCallback" in window) {
        window.requestIdleCallback(start, { timeout: 5000 })
    } else {
        setTimeout(start, 2000)
    }
}

const VARIATION = "\uFE0F"

export function standardForm(emoji: string) {
    const bare = emoji.replaceAll(VARIATION, "")
    return [...bare].length === 1 && /^\p{Emoji_Presentation}$/u.test(bare) ? bare : emoji
}

const asList = (value: string | string[] | undefined) => (Array.isArray(value) ? value : value ? [value] : [])
const withoutVariation = (emoji: string) => emoji.replaceAll("️", "")

function skinsOf(skins: CompactSkin[] | undefined): string[] {
    const byTone: string[] = []
    for (const skin of skins ?? []) {
        const modifiers = skin.hexcode.split("-").filter((part) => TONE_MODIFIERS.includes(part))
        const tone = TONE_MODIFIERS.indexOf(modifiers[0])
        if (tone >= 0 && modifiers.every((modifier) => modifier === modifiers[0]) && !byTone[tone]) {
            byTone[tone] = skin.unicode
        }
    }
    return byTone.length === TONE_MODIFIERS.length && byTone.every(Boolean) ? byTone : []
}

export function loadEmoji(): Promise<EmojiEntry[]> {
    loading ??= Promise.all([
        import("emojibase-data/en/compact.json"),
        import("emojibase-data/en/shortcodes/iamcal.json"),
        import("emojibase-data/en/shortcodes/github.json"),
    ]).then(([compact, slackCodes, githubCodes]) => {
        const slack = slackCodes.default as Shortcodes
        const github = githubCodes.default as Shortcodes
        const entries = (compact.default as CompactEmoji[])
            .filter((entry) => entry.group !== undefined && entry.group !== 2)
            .map((entry) => ({
                emoji: standardForm(entry.unicode),
                name: entry.label,
                codes: [...new Set([...asList(slack[entry.hexcode]), ...asList(github[entry.hexcode])])],
                slackName: asList(slack[entry.hexcode])[0] ?? null,
                tags: entry.tags ?? [],
                group: entry.group ?? 8,
                order: entry.order ?? 0,
                skins: skinsOf(entry.skins),
            }))
            .sort((first, second) => first.order - second.order)
        byEmoji.clear()
        for (const entry of entries) {
            byEmoji.set(withoutVariation(entry.emoji), { entry, tone: 0 })
            entry.skins.forEach((skin, index) => byEmoji.set(withoutVariation(skin), { entry, tone: index + 1 }))
        }
        loaded = entries
        return loaded
    })
    return loading
}

export const lookUpEmoji = (emoji: string) => byEmoji.get(withoutVariation(emoji)) ?? null

export const withTone = (entry: EmojiEntry, tone: number) => (tone > 0 && entry.skins.length ? entry.skins[tone - 1] : entry.emoji)

export function slackNameOf(emoji: string): string | null {
    const custom = customNameOf(emoji)
    if (custom) {
        return custom
    }
    const found = lookUpEmoji(emoji)
    if (!found?.entry.slackName) {
        return null
    }
    return found.tone > 0 ? `${found.entry.slackName}::skin-tone-${found.tone + 1}` : found.entry.slackName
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

export function entryForCode(entries: EmojiEntry[], code: string): EmojiEntry | null {
    const wanted = code.toLowerCase()
    return entries.find((entry) => entry.codes.includes(wanted)) ?? null
}
