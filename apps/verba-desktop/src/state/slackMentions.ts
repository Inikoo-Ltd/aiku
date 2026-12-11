export const MENTION_MARK = String.fromCharCode(0xe000)

const EVERYONE = /(^|[\s(])@(here|channel)(?![\p{L}\p{N}_-])/gu

export function markEveryoneMentions(text: string): string {
    return text
        .split(/(```[\s\S]*?```|`[^`\n]*`)/)
        .map((part, index) => (index % 2 === 1 ? part : part.replace(EVERYONE, (_match, before: string, code: string) => `${before}${MENTION_MARK}!${code}${MENTION_MARK}`)))
        .join("")
}

export const notifiesEveryone = (text: string) => /(^|[\s(])@(channel|here|everyone)\b|!(here|channel)/.test(text)
