import { polyfillCountryFlagEmojis } from "country-flag-emoji-polyfill"
import flagFontUrl from "country-flag-emoji-polyfill/dist/TwemojiCountryFlags.woff2?url"

export const FLAG_FONT = "Twemoji Country Flags"

let isUsed = false

export function useFlagEmojiFont() {
    isUsed = polyfillCountryFlagEmojis(FLAG_FONT, flagFontUrl)
}

export function whenFlagFontReady(): Promise<void> {
    if (!isUsed || !document.fonts) {
        return Promise.resolve()
    }
    return document.fonts.load(`24px "${FLAG_FONT}"`, "🇧🇧").then(() => undefined, () => undefined)
}
