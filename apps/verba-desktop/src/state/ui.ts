import { reactive } from "vue"
import type { ChatTarget } from "./verba"

export const ui = reactive({
    isShortcutsOpen: false,
    isJumpOpen: false,
    pendingDeskSearch: null as string | null,
    searchIn: null as ChatTarget | null,
})

export function searchInChat(target: ChatTarget | null) {
    ui.searchIn = target
    ui.isJumpOpen = true
}
