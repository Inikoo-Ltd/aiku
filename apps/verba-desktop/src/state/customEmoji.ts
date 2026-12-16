import catRoombaUrl from "../emoji/cat-roomba.gif?url"
import catjamUrl from "../emoji/catjam.gif?url"
import type { EmojiEntry } from "./emojiData"

export const CUSTOM_GROUP = -1

const PICTURES = new Map([
    ["catjam", catjamUrl],
    ["cat-roomba", catRoombaUrl],
])

const CUSTOM_CODE = /^:([^\s:]+):$/
const CODE_IN_TEXT = /:([a-z0-9_+-]+):/g
const PROTECTED_HTML = /(<code>[\s\S]*?<\/code>|<pre>[\s\S]*?<\/pre>|<a [^>]*>[\s\S]*?<\/a>|<[^>]+>)/g
const JOINED_TO_WORD = /[\p{L}\p{N}/]/u

export const customNameOf = (emoji: string) => CUSTOM_CODE.exec(emoji)?.[1] ?? null

export function pictureOf(emoji: string): string | null {
    const name = customNameOf(emoji)
    return name ? PICTURES.get(name) ?? null : null
}

export const customEntries: EmojiEntry[] = [...PICTURES.keys()].map((name, index, names) => ({
    emoji: `:${name}:`,
    name: name.replace(/[_-]+/g, " "),
    codes: [name],
    slackName: name,
    tags: [],
    group: CUSTOM_GROUP,
    order: index - names.length,
    skins: [],
}))

export const customEntryOf = (emoji: string) => customEntries.find((entry) => entry.emoji === emoji) ?? null

function picturesInText(text: string): string {
    return text.replace(CODE_IN_TEXT, (code, _name: string, offset: number) => {
        const source = offset > 0 && JOINED_TO_WORD.test(text[offset - 1]) ? null : pictureOf(code)
        return source ? `<img class="custom-emoji" src="${source}" alt="${code}" title="${code}" draggable="false">` : code
    })
}

export function withCustomEmoji(html: string): string {
    if (!html.includes(":")) {
        return html
    }
    return html.split(PROTECTED_HTML).map((part, index) => (index % 2 ? part : picturesInText(part))).join("")
}
