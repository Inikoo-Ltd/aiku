import { invoke } from "@tauri-apps/api/core"
import { watch } from "vue"
import { apiRequest, useAcceptLanguage } from "../api/http"
import { LANGUAGES, locale, t, useLanguage, type LanguageCode } from "./index"

watch(locale, () => {
    void invoke("set_tray_labels", { open: t("Open Verba"), pause: t("Pause pop-ups for 1 hour"), settings: t("Settings"), updates: t("Check for updates"), quit: t("Quit Verba"), sections: [t("Home"), t("Verbs"), "V·Ops", "V·Desks", t("Activity"), t("Calls")] }).catch(() => undefined)
}, { immediate: true })

const supported = (code: string | null | undefined): LanguageCode | null => LANGUAGES.find((language) => language.code.toLowerCase() === (code ?? "").toLowerCase())?.code ?? null

export async function chooseLanguage(code: LanguageCode) {
    await useLanguage(code)
    useAcceptLanguage(code)
    await apiRequest("PATCH", "profile/language", { language: code })
}

let pickedBeforeSignIn: LanguageCode | null = null

export async function pickLanguageBeforeSignIn(code: LanguageCode) {
    pickedBeforeSignIn = code
    await useLanguage(code)
    useAcceptLanguage(code)
}

export async function followAccountLanguage(accountCode: string | null | undefined) {
    if (pickedBeforeSignIn) {
        const picked = pickedBeforeSignIn
        pickedBeforeSignIn = null
        if (supported(accountCode) !== picked) {
            await apiRequest("PATCH", "profile/language", { language: picked }).catch(() => undefined)
        }
        return
    }
    const code = supported(accountCode)
    if (!code) {
        useAcceptLanguage(locale.value)
        return
    }
    if (code !== locale.value) {
        await useLanguage(code)
    }
    useAcceptLanguage(code)
}
