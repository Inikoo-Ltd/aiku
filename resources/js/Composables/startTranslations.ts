import { I18n } from "laravel-vue-i18n"
import { loadDateLocale } from "@/Composables/loadDateLocale"

const WAIT_LIMIT_MS = 5000

const languages = import.meta.glob<{ default: Record<string, string> }>("../../../lang/*.json")

/**
 * Labels kept in a constant are translated once, when their page starts, so the first page waits for its language file.
 * English does not wait: its labels are their own keys.
 */
export const startTranslations = (): Promise<void> => {
    const isEnglish = document.documentElement.lang.startsWith("en")

    const languageLoaded = new Promise<void>((resolve) => {
        I18n.getSharedInstance({
            resolve: async (lang: string) => {
                const [messages] = await Promise.all([languages[`../../../lang/${lang}.json`](), loadDateLocale(lang)])
                return messages
            },
            onLoad: () => resolve(),
        }, true)
    })

    return isEnglish ? Promise.resolve() : Promise.race([languageLoaded, new Promise<void>((resolve) => setTimeout(resolve, WAIT_LIMIT_MS))])
}
