const RIGHT_TO_LEFT_LOCALES = ["ar", "he", "ur"]

export const isRightToLeft = (locale: string) => RIGHT_TO_LEFT_LOCALES.includes(locale)
