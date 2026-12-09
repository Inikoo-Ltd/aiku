import { reactive } from "vue"
import { phrase } from "../i18n"
import { lookUpEmoji } from "./emojiData"
import { localStoreUser, readPreference, writePreference } from "./localStore"

const TONE_KEY = "emoji.tone"
const RECENT_KEY = "emoji.recent"
const RECENT_LIMIT = 32

export const SKIN_TONES = [
    { tone: 0, hand: "✋", label: phrase("Default skin tone") },
    { tone: 1, hand: "✋🏻", label: phrase("Light skin tone") },
    { tone: 2, hand: "✋🏼", label: phrase("Medium-light skin tone") },
    { tone: 3, hand: "✋🏽", label: phrase("Medium skin tone") },
    { tone: 4, hand: "✋🏾", label: phrase("Medium-dark skin tone") },
    { tone: 5, hand: "✋🏿", label: phrase("Dark skin tone") },
]

export const emojiPreferences = reactive({ tone: 0, recent: [] as string[] })

let loadedFor: number | null = null

export async function loadEmojiPreferences() {
    const userId = localStoreUser()
    if (loadedFor === userId) {
        return
    }
    loadedFor = userId
    const [tone, recent] = await Promise.all([readPreference(TONE_KEY), readPreference(RECENT_KEY)])
    const savedTone = Number(tone)
    emojiPreferences.tone = Number.isInteger(savedTone) && savedTone >= 0 && savedTone < SKIN_TONES.length ? savedTone : 0
    try {
        const list = JSON.parse(recent ?? "[]")
        emojiPreferences.recent = Array.isArray(list) ? list.filter((item): item is string => typeof item === "string").slice(0, RECENT_LIMIT) : []
    } catch {
        emojiPreferences.recent = []
    }
}

export function setSkinTone(tone: number) {
    emojiPreferences.tone = tone
    void writePreference(TONE_KEY, String(tone))
}

export function rememberEmoji(emoji: string) {
    const base = lookUpEmoji(emoji)?.entry.emoji ?? emoji
    emojiPreferences.recent = [base, ...emojiPreferences.recent.filter((item) => item !== base)].slice(0, RECENT_LIMIT)
    void writePreference(RECENT_KEY, JSON.stringify(emojiPreferences.recent))
}
