/*
 * Author Louis Perez
 * Created on 09-12-2026-13h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

import { reactive } from "vue"
import { lookUpEmoji } from "@/Composables/emojiCatalogue"

const RECENT_KEY = "staff-chat-recent-emojis"
const TONE_KEY = "staff-chat-emoji-tone"
const RECENT_LIMIT = 32

export const SKIN_TONES = [
    { tone: 0, hand: "✋", label: "Default skin tone" },
    { tone: 1, hand: "✋🏻", label: "Light skin tone" },
    { tone: 2, hand: "✋🏼", label: "Medium-light skin tone" },
    { tone: 3, hand: "✋🏽", label: "Medium skin tone" },
    { tone: 4, hand: "✋🏾", label: "Medium-dark skin tone" },
    { tone: 5, hand: "✋🏿", label: "Dark skin tone" },
]

function readRecent(): string[] {
    try {
        const list = JSON.parse(localStorage.getItem(RECENT_KEY) ?? "[]")
        return Array.isArray(list) ? list.filter((item): item is string => typeof item === "string").slice(0, RECENT_LIMIT) : []
    } catch {
        return []
    }
}

function readTone(): number {
    const tone = Number(localStorage.getItem(TONE_KEY))
    return Number.isInteger(tone) && tone >= 0 && tone < SKIN_TONES.length ? tone : 0
}

export const emojiPreferences = reactive({ tone: 0, recent: [] as string[], isRead: false })

export function readEmojiPreferences() {
    if (emojiPreferences.isRead) {
        return
    }
    emojiPreferences.tone = readTone()
    emojiPreferences.recent = readRecent()
    emojiPreferences.isRead = true
}

export function setSkinTone(tone: number) {
    emojiPreferences.tone = tone
    localStorage.setItem(TONE_KEY, String(tone))
}

export function rememberEmoji(emoji: string) {
    const base = lookUpEmoji(emoji)?.entry.emoji ?? emoji
    emojiPreferences.recent = [base, ...emojiPreferences.recent.filter((item) => item !== base)].slice(0, RECENT_LIMIT)
    localStorage.setItem(RECENT_KEY, JSON.stringify(emojiPreferences.recent))
}
