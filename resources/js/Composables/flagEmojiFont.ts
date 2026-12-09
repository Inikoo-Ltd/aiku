/*
 * Author Louis Perez
 * Created on 09-12-2026-12h-30m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

import { polyfillCountryFlagEmojis } from "country-flag-emoji-polyfill"

export const FLAG_EMOJI_FONT = "Twemoji Country Flags"

export function useFlagEmojiFont(fontUrl: string, polyfill: (fontName: string, fontUrl: string) => boolean = polyfillCountryFlagEmojis): boolean {
    return polyfill(FLAG_EMOJI_FONT, fontUrl)
}
