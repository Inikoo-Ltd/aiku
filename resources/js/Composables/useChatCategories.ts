/*
 * Author Louis Perez
 * Created on 11-12-2026-15h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

import axios from "axios"
import { ref } from "vue"

export type ChatCategorySection = "verbs" | "desks" | "ops"

export interface ChatCategory {
    id: string
    section: ChatCategorySection
    name: string
    items: string[]
}

export type MyChatLists = { starred?: string[]; muted?: number[]; categories?: ChatCategory[] }

export const CHAT_CATEGORY_NAME_LENGTH = 40
export const withinCategoryLimit = (name: string) => [...name].slice(0, CHAT_CATEGORY_NAME_LENGTH).join("")
export const CHAT_CATEGORIES_PER_SECTION = 30
export const CHAT_DRAG_TYPE = "application/x-verba-chat"

const SECTIONS: ChatCategorySection[] = ["verbs", "desks", "ops"]
const CATEGORY_ID = /^[A-Za-z0-9_-]{1,24}$/
const CHAT_KEY = /^(slack-\d+|dm-[0-9A-Za-z]{26})$/

export const myStarredKeys = ref<string[]>([])
export const myChatCategories = ref<ChatCategory[]>([])
export const chatListsError = ref<"categories" | "starred" | null>(null)

let cacheOwnerId: number | null = null
let pendingSaves = 0
let confirmedCategories: ChatCategory[] = []
let waitingCategories: ChatCategory[] | null = null
let isSendingCategories = false

const cacheKeyOf = (userId: number) => `verba.chat-categories.${userId}`

const cleanStarred = (value: unknown): string[] => (Array.isArray(value) ? value.filter((key): key is string => typeof key === "string" && CHAT_KEY.test(key)) : [])

const cleanCategories = (value: unknown): ChatCategory[] => {
    if (!Array.isArray(value)) return []
    const placed = new Set<string>()
    const ids = new Set<string>()
    return value.flatMap((category) => {
        if (!category || typeof category !== "object") return []
        const { id, section, name, items } = category as Record<string, unknown>
        if (typeof id !== "string" || !CATEGORY_ID.test(id) || ids.has(id)) return []
        if (!SECTIONS.includes(section as ChatCategorySection)) return []
        const trimmedName = typeof name === "string" ? [...name.trim()].slice(0, CHAT_CATEGORY_NAME_LENGTH).join("").trim() : ""
        if (!trimmedName) return []
        ids.add(id)
        const keptItems = (Array.isArray(items) ? items : []).filter((key): key is string => typeof key === "string" && CHAT_KEY.test(key) && !placed.has(key))
        keptItems.forEach((key) => placed.add(key))
        return [{ id, section: section as ChatCategorySection, name: trimmedName, items: keptItems }]
    })
}

const readCachedCategories = (userId: number): ChatCategory[] | null => {
    try {
        const stored = localStorage.getItem(cacheKeyOf(userId))
        return stored ? cleanCategories(JSON.parse(stored)) : null
    } catch {
        return null
    }
}

const writeCachedCategories = () => {
    if (!cacheOwnerId) return
    try {
        localStorage.setItem(cacheKeyOf(cacheOwnerId), JSON.stringify(myChatCategories.value))
    } catch {
        return
    }
}

const setCategories = (categories: ChatCategory[]) => {
    myChatCategories.value = categories
    writeCachedCategories()
}

export const startChatLists = (lists: MyChatLists, userId: number | null | undefined) => {
    cacheOwnerId = userId ?? null
    if (lists.starred !== undefined) myStarredKeys.value = cleanStarred(lists.starred)
    if (lists.categories !== undefined) setCategories(cleanCategories(lists.categories))
    else if (userId) myChatCategories.value = readCachedCategories(userId) ?? myChatCategories.value
    confirmedCategories = myChatCategories.value
}

export const applyMyChatLists = (lists: MyChatLists) => {
    if (lists.categories !== undefined) confirmedCategories = cleanCategories(lists.categories)
    if (pendingSaves > 0) return
    if (lists.starred !== undefined) myStarredKeys.value = cleanStarred(lists.starred)
    if (lists.categories !== undefined) setCategories(confirmedCategories)
}

const saveChatLists = (payload: { desk_starred?: string[]; chat_categories?: ChatCategory[] }, restore: () => void) => {
    pendingSaves++
    chatListsError.value = null
    axios.patch(route("grp.models.profile.update"), payload)
        .catch(() => {
            restore()
            chatListsError.value = payload.chat_categories ? "categories" : "starred"
        })
        .finally(() => {
            pendingSaves = Math.max(0, pendingSaves - 1)
        })
}

export const isChatStarred = (key: string) => myStarredKeys.value.includes(key)

export const toggleChatStar = (key: string) => {
    const before = myStarredKeys.value
    myStarredKeys.value = isChatStarred(key) ? before.filter((starred) => starred !== key) : [...before, key]
    saveChatLists({ desk_starred: myStarredKeys.value }, () => (myStarredKeys.value = before))
}

const sendWaitingCategories = async () => {
    isSendingCategories = true
    pendingSaves++
    try {
        while (waitingCategories) {
            const sending = waitingCategories
            waitingCategories = null
            try {
                await axios.patch(route("grp.models.profile.update"), { chat_categories: sending })
                confirmedCategories = sending
            } catch {
                if (!waitingCategories) {
                    setCategories(confirmedCategories)
                    chatListsError.value = "categories"
                }
            }
        }
    } finally {
        isSendingCategories = false
        pendingSaves = Math.max(0, pendingSaves - 1)
    }
}

const saveCategories = (next: ChatCategory[]) => {
    setCategories(next)
    chatListsError.value = null
    waitingCategories = next
    if (!isSendingCategories) void sendWaitingCategories()
}

const withoutKey = (categories: ChatCategory[], key: string) => categories.map((category) => (category.items.includes(key) ? { ...category, items: category.items.filter((item) => item !== key) } : category))

const newCategoryId = () => ("c" + Date.now().toString(36) + Math.random().toString(36).slice(2, 6)).slice(0, 24)

export const categoriesOfSection = (section: ChatCategorySection) => myChatCategories.value.filter((category) => category.section === section)

export const chatCategoryOf = (section: ChatCategorySection, key: string) => categoriesOfSection(section).find((category) => category.items.includes(key)) ?? null

export const canAddChatCategory = (section: ChatCategorySection) => categoriesOfSection(section).length < CHAT_CATEGORIES_PER_SECTION

export const createChatCategory = (section: ChatCategorySection, name: string, key?: string | null): boolean => {
    const trimmedName = [...name.trim()].slice(0, CHAT_CATEGORY_NAME_LENGTH).join("").trim()
    if (!trimmedName || !canAddChatCategory(section)) return false
    const base = key ? withoutKey(myChatCategories.value, key) : myChatCategories.value
    saveCategories([...base, { id: newCategoryId(), section, name: trimmedName, items: key ? [key] : [] }])
    return true
}

export const renameChatCategory = (id: string, name: string) => {
    const trimmedName = [...name.trim()].slice(0, CHAT_CATEGORY_NAME_LENGTH).join("").trim()
    const category = myChatCategories.value.find((candidate) => candidate.id === id)
    if (!trimmedName || !category || category.name === trimmedName) return
    saveCategories(myChatCategories.value.map((candidate) => (candidate.id === id ? { ...candidate, name: trimmedName } : candidate)))
}

export const moveChatCategory = (id: string, step: 1 | -1) => {
    const all = myChatCategories.value
    const index = all.findIndex((category) => category.id === id)
    if (index === -1) return
    const section = all[index].section
    let neighbour = index + step
    while (neighbour >= 0 && neighbour < all.length && all[neighbour].section !== section) neighbour += step
    if (neighbour < 0 || neighbour >= all.length) return
    const next = [...all]
    ;[next[index], next[neighbour]] = [next[neighbour], next[index]]
    saveCategories(next)
}

export const deleteChatCategory = (id: string) => {
    if (!myChatCategories.value.some((category) => category.id === id)) return
    saveCategories(myChatCategories.value.filter((category) => category.id !== id))
}

export const moveChatToCategory = (key: string, id: string | null) => {
    const current = myChatCategories.value.find((category) => category.items.includes(key)) ?? null
    if ((current?.id ?? null) === id) return
    if (id && !myChatCategories.value.some((category) => category.id === id)) return
    const base = withoutKey(myChatCategories.value, key)
    saveCategories(id ? base.map((category) => (category.id === id ? { ...category, items: [...category.items, key] } : category)) : base)
}
