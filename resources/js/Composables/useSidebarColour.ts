/**
 * Author: Vika Aqordi
 * Created on 18-12-2026
 * Github: https://github.com/aqordeon
 * Copyright: 2026
 */

import { reactive, ref } from "vue"
import axios from "axios"
import { applyChatTheme, rightBarThemeKey } from "@/Composables/useChatThemes"
import { ctrans } from "@/Composables/useTrans"

const DEFAULT_SIDEBAR_COLOUR = "classic"

const sidebar = reactive({ chat_theme: DEFAULT_SIDEBAR_COLOUR, right_bar_theme: rightBarThemeKey(DEFAULT_SIDEBAR_COLOUR) })
const sidebarError = ref<string | null>(null)
let saved = { ...sidebar }

export const setSavedSidebarColour = (key?: string | null, rightBarKey: string = sidebar.right_bar_theme) => {
    saved = { chat_theme: key ?? DEFAULT_SIDEBAR_COLOUR, right_bar_theme: rightBarThemeKey(rightBarKey) }
    Object.assign(sidebar, saved)
    applyChatTheme(saved.chat_theme, saved.right_bar_theme)
}

const saveSidebar = async () => {
    sidebarError.value = null
    const chosen = { ...sidebar }
    applyChatTheme(chosen.chat_theme, chosen.right_bar_theme)
    try {
        await axios.patch(route("grp.models.profile.update"), chosen)
        saved = chosen
    } catch {
        if (sidebar.chat_theme !== chosen.chat_theme || sidebar.right_bar_theme !== chosen.right_bar_theme) return
        setSavedSidebarColour(saved.chat_theme, saved.right_bar_theme)
        sidebarError.value = ctrans("The sidebar colour could not be saved. Try again.")
    }
}

export const useSidebarColour = () => ({ sidebar, sidebarError, saveSidebar })
