/*
 * Author Louis Perez
 * Created on 30-11-2026-11h-30m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

import { ref, type Ref } from "vue"

type RoomKind = "team" | "desk"

const keyOf = (kind: RoomKind) => `verba-${kind}-room-collapsed`

const readCollapsed = (kind: RoomKind): boolean => {
    try {
        return localStorage.getItem(keyOf(kind)) === "1"
    } catch {
        return false
    }
}

const collapsed: Record<RoomKind, Ref<boolean>> = { team: ref(readCollapsed("team")), desk: ref(readCollapsed("desk")) }

const setCollapsed = (kind: RoomKind, isCollapsed: boolean) => {
    collapsed[kind].value = isCollapsed
    try {
        localStorage.setItem(keyOf(kind), collapsed[kind].value ? "1" : "0")
    } catch {
        return
    }
}

const isMembersRequested = ref(false)

export const useVerbaRoom = (kind: RoomKind) => ({
    isRoomCollapsed: collapsed[kind],
    isMembersRequested,
    toggleRoom: () => setCollapsed(kind, !collapsed[kind].value),
    openRoom: () => setCollapsed(kind, false),
})
