const RIGHT_TO_LEFT_LOCALES = ["ar", "he", "ur"]

export const isRightToLeft = (locale: string) => RIGHT_TO_LEFT_LOCALES.includes(locale)

const pageIsRightToLeft = () => typeof document !== "undefined" && document.documentElement.dir === "rtl"

export const leftToRightBlockStyle = () => pageIsRightToLeft() ? { direction: "ltr", textAlign: "right" } as const : undefined

export const leftToRightText = (text: string) => text && pageIsRightToLeft() ? `\u200E${text}\u200E` : text
