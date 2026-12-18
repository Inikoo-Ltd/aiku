/**
 * Author: Vika Aqordi
 * Created on 18-12-2026
 * Github: https://github.com/aqordeon
 * Copyright: 2026
 */

import { reactive, ref } from "vue"
import axios from "axios"
import { applyChatTheme } from "@/Composables/useChatThemes"
import { ctrans } from "@/Composables/useTrans"

const DEFAULT_SIDEBAR_COLOUR = "classic"

const sidebar = reactive({ chat_theme: DEFAULT_SIDEBAR_COLOUR })
const sidebarError = ref<string | null>(null)
let savedColour = DEFAULT_SIDEBAR_COLOUR

export const setSavedSidebarColour = (key?: string | null) => {
    savedColour = key ?? DEFAULT_SIDEBAR_COLOUR
    sidebar.chat_theme = savedColour
    applyChatTheme(savedColour)
}

const saveSidebar = async () => {
    sidebarError.value = null
    const chosen = sidebar.chat_theme
    try {
        await axios.patch(route("grp.models.profile.update"), { chat_theme: chosen })
        savedColour = chosen
    } catch {
        if (sidebar.chat_theme !== chosen) return
        setSavedSidebarColour(savedColour)
        sidebarError.value = ctrans("The sidebar colour could not be saved. Try again.")
    }
}

export const useSidebarColour = () => ({ sidebar, sidebarError, saveSidebar })
