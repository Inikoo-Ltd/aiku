import { getActiveLanguage } from "laravel-vue-i18n"

export const dateLocaleFor = (aikuLanguage: string, browserLanguage: string): string | undefined => {
    if (/^en\b/.test(aikuLanguage)) {
        return /^en\b/.test(browserLanguage) ? undefined : "en-GB"
    }
    return `${aikuLanguage.replace("_", "-")}-u-ca-gregory-nu-latn`
}

export const dateLocale = (): string | undefined => dateLocaleFor(getActiveLanguage(), navigator.language)

export const weekdayInitials = (date: Date, locale = dateLocale()): string => {
    const name = date.toLocaleDateString(locale, { weekday: "short" })
    return /^[\p{Script=Latin}\p{Script=Cyrillic}\p{Script=Greek}]/u.test(name) ? name.slice(0, 2) : date.toLocaleDateString(locale, { weekday: "narrow" })
}
