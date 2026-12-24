/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 25 Dec 2026 00:40:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

import "../../css/app.css"
import { createApp } from "vue"
import { i18nVue } from "laravel-vue-i18n"
import NotesApp from "@/VerbaNotes/NotesApp.vue"
import { setColorStyleRoot } from "@/Composables/useApp"
import { useAppAccentVariables } from "@/Composables/useAppAccent"
import { useColorTheme } from "@/Composables/useStockList"
import { applyChatTheme } from "@/Composables/useChatThemes"
import { startNotes, type NotesPageData } from "@/VerbaNotes/notesStore"

const data: NotesPageData = JSON.parse(document.getElementById("notes-data")!.textContent!)
const theme = data.app_theme?.length ? data.app_theme : useColorTheme[0]

setColorStyleRoot(theme)
useAppAccentVariables(() => theme)
applyChatTheme(data.chat_theme)

createApp(NotesApp)
    .directive("tooltip", {})
    .use(i18nVue, {
        resolve: async (lang: string) => {
            const languages = import.meta.glob("../../../lang/*.json")
            return await languages[`../../../lang/${lang}.json`]()
        },
    })
    .mount("#notes")

startNotes(data)
