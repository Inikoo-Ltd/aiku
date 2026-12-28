import { ref, shallowRef } from "vue"

export type PluralForms = Partial<Record<Intl.LDMLPluralRule, string>> & { other: string }
type Messages = Record<string, string | PluralForms>

export const LANGUAGES = [
    { code: "en", name: "English" },
    { code: "bg", name: "Български" },
    { code: "bn", name: "বাংলা" },
    { code: "cs", name: "Čeština" },
    { code: "da", name: "Dansk" },
    { code: "de", name: "Deutsch" },
    { code: "el", name: "Ελληνικά" },
    { code: "es", name: "Español" },
    { code: "et", name: "Eesti" },
    { code: "fi", name: "Suomi" },
    { code: "fr", name: "Français" },
    { code: "hi", name: "हिन्दी" },
    { code: "hr", name: "Hrvatski" },
    { code: "hu", name: "Magyar" },
    { code: "id", name: "Bahasa Indonesia" },
    { code: "it", name: "Italiano" },
    { code: "ja", name: "日本語" },
    { code: "ko", name: "한국어" },
    { code: "lt", name: "Lietuvių" },
    { code: "lv", name: "Latviešu" },
    { code: "ms", name: "Bahasa Melayu" },
    { code: "nb", name: "Norsk bokmål" },
    { code: "ne", name: "नेपाली" },
    { code: "nl", name: "Nederlands" },
    { code: "pl", name: "Polski" },
    { code: "pt", name: "Português" },
    { code: "ro", name: "Română" },
    { code: "ru", name: "Русский" },
    { code: "sk", name: "Slovenčina" },
    { code: "sl", name: "Slovenščina" },
    { code: "sv", name: "Svenska" },
    { code: "th", name: "ไทย" },
    { code: "tr", name: "Türkçe" },
    { code: "uk", name: "Українська" },
    { code: "vi", name: "Tiếng Việt" },
    { code: "zh-Hans", name: "简体中文" },
    { code: "zh-Hant", name: "繁體中文" },
] as const

export type LanguageCode = (typeof LANGUAGES)[number]["code"]

const STORAGE_KEY = "verba.language"
const loaders = import.meta.glob<{ default: Messages }>("./locales/*.json")

export const locale = ref<LanguageCode>("en")
const messages = shallowRef<Messages>({})
let plurals = new Intl.PluralRules("en")

const isLanguage = (code: string | null | undefined): code is LanguageCode => !!code && LANGUAGES.some((language) => language.code === code)

function fill(text: string, replacements?: Record<string, string | number>) {
    if (!replacements) {
        return text
    }
    return Object.keys(replacements)
        .sort((a, b) => b.length - a.length)
        .reduce((result, key) => result.split(`:${key}`).join(String(replacements[key])), text)
}

export function t(text: string, replacements?: Record<string, string | number>): string {
    void locale.value
    const translated = messages.value[text]
    return fill(typeof translated === "string" && translated ? translated : text, replacements)
}

export function tp(one: string, other: string, count: number, replacements?: Record<string, string | number>): string {
    void locale.value
    const forms = messages.value[other]
    const all = { count, ...replacements }
    if (forms && typeof forms === "object") {
        return fill(forms[plurals.select(count)] ?? forms.other, all)
    }
    return fill(plurals.select(count) === "one" ? one : other, all)
}

export const phrase = (text: string) => text

export const localeTag = () => locale.value

export function bestLanguageFor(preferred: readonly string[]): LanguageCode {
    for (const wanted of preferred) {
        const exact = LANGUAGES.find((language) => language.code.toLowerCase() === wanted.toLowerCase())
        if (exact) {
            return exact.code
        }
        const base = wanted.split("-")[0].toLowerCase().replace(/^no$/, "nb")
        if (base === "zh") {
            return /[-_](hant|tw|hk|mo)\b/i.test(wanted) ? "zh-Hant" : "zh-Hans"
        }
        const close = LANGUAGES.find((language) => language.code.split("-")[0].toLowerCase() === base)
        if (close) {
            return close.code
        }
    }
    return "en"
}

export async function useLanguage(code: string | null | undefined): Promise<LanguageCode> {
    const chosen: LanguageCode = isLanguage(code) ? code : "en"
    const loader = loaders[`./locales/${chosen}.json`]
    const loaded = loader ? (await loader().catch(() => ({ default: {} }))).default : {}
    messages.value = loaded
    plurals = new Intl.PluralRules(chosen)
    locale.value = chosen
    document.documentElement.lang = chosen
    localStorage.setItem(STORAGE_KEY, chosen)
    return chosen
}

export function rememberedLanguage(): LanguageCode | null {
    const saved = localStorage.getItem(STORAGE_KEY)
    return isLanguage(saved) ? saved : null
}

export function startLanguage() {
    return useLanguage(rememberedLanguage() ?? bestLanguageFor(navigator.languages ?? [navigator.language]))
}
