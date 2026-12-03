/*
 * Author Louis Perez
 * Created on 03-12-2026-21h-35m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

import { reactive } from "vue"
import axios from "axios"
import { usePage } from "@inertiajs/vue3"

const saved = reactive<Record<number, string | null>>({})

const stored = (): Record<string, string> => ((usePage().props as any)?.auth?.user?.settings?.chat_nicknames ?? {}) as Record<string, string>

export const nicknameOf = (userId: number | null | undefined): string | null => {
    if (!userId) return null
    if (userId in saved) return saved[userId]
    return stored()[String(userId)] ?? null
}

export const nameFor = (userId: number | null | undefined, name: string | null | undefined): string => nicknameOf(userId) ?? name ?? ""

export const nameWithOriginal = (userId: number | null | undefined, name: string | null | undefined): string => {
    const nickname = nicknameOf(userId)
    return nickname && name && nickname !== name ? `${nickname} (${name})` : nickname ?? name ?? ""
}

export const saveNickname = async (userId: number, nickname: string | null): Promise<void> => {
    const { data } = await axios.post(route("grp.chat.staff.people.nickname", userId), { nickname: nickname?.trim() || null })
    saved[userId] = (data?.nicknames ?? {})[String(userId)] ?? null
}
