export type StaffMarkdownStyle = { link: string, code: string, pre: string, quote: string, heading: string, rule: string, item: string, marker: string }

const escapeHtml = (text: string) => text.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;")

const LABELLED_LINK = /\[([^[\]\n]+)\]\((https?:\/\/[^\s()<>"]+)\)/gi
const BARE_LINK = /(?:https?:\/\/|\bwww\.)[^\s<>"'\u0001]+/gi
const TRAILING_PUNCTUATION = /[.,;:!?)\]]+$/
const PLACEHOLDER = /\u0001(\d+)\u0001/g
const CUSTOM_EMOJI = /:((?=[a-z0-9_+'-]*[a-z])[a-z0-9][a-z0-9_+'-]*):/g

const EMPHASIS_END = "(?=[\\s).,!?:;]|$)"

const EMPHASIS_RULES: [RegExp, string][] = [
    [new RegExp(`(^|[\\s(])\\*\\*(?=\\S)([^\\n]*?\\S)\\*\\*${EMPHASIS_END}`, "g"), "strong"],
    [new RegExp(`(^|[\\s(])__(?=\\S)([^\\n]*?\\S)__${EMPHASIS_END}`, "g"), "strong"],
    [new RegExp(`(^|[\\s(])~~(?=\\S)([^\\n]*?\\S)~~${EMPHASIS_END}`, "g"), "del"],
    [new RegExp(`(^|[\\s(>])\\*([^*\\n]+)\\*${EMPHASIS_END}`, "g"), "strong"],
    [new RegExp(`(^|[\\s(>])_([^_\\n]+)_${EMPHASIS_END}`, "g"), "em"],
    [new RegExp(`(^|[\\s(>])~([^~\\n]+)~${EMPHASIS_END}`, "g"), "del"],
]

const QUOTE_LINE = /^&gt;\s?/
const RULE_LINE = /^\s{0,3}([-*_])(\s*\1){2,}\s*$/
const HEADING_LINE = /^\s{0,3}(#{1,6})\s+(.+?)\s*#*\s*$/
const LIST_LINE = /^([ \t]*)([-*+]|\d{1,9}[.)])[ \t]+(.*)$/
const MAX_LIST_LEVEL = 6

/**
 * Renders a staff message the way Verba Desktop does (renderMrkdwn): **bold**, __bold__, *bold*, _italic_,
 * ~~strike~~, ~strike~, `code`, ``` blocks, [label](url) and bare links, - bullets, 1. numbered lists, > quotes, # headings and ---
 * lines. Code and links are taken out before anything else, so nothing inside them is read as formatting, and
 * every other character is escaped before a tag is added. A custom emoji (":name:") that customEmojiUrl knows becomes its image. decorate adds mentions and references to escaped text.
 */
export const renderStaffMarkdown = (text: string, style: StaffMarkdownStyle, decorate: (html: string) => string = (html) => html, customEmojiUrl: (name: string) => string | null = () => null): string => {
    const kept: string[] = []
    const keep = (html: string) => `\u0001${kept.push(html) - 1}\u0001`
    const anchor = (url: string, label: string, titled: boolean) => {
        const href = escapeHtml(url)
        return `<a href="${href}"${titled ? ` title="${href}"` : ""} target="_blank" rel="noopener noreferrer" class="break-all ${style.link}">${escapeHtml(label)}</a>`
    }

    const shielded = text
        .replace(/[\u0001\u0002]/g, "")
        .replace(/\r\n?/g, "\n")
        .replace(/\n?```([\s\S]+?)```\n?/g, (_match, code: string) => keep(`<pre class="${style.pre}">${escapeHtml(code.replace(/^\n|\n$/g, ""))}</pre>`))
        .replace(/`([^`\n]+)`/g, (_match, code: string) => keep(`<code class="${style.code}">${escapeHtml(code)}</code>`))
        .replace(LABELLED_LINK, (_match, label: string, url: string) => keep(anchor(url, label, true)))
        .replace(BARE_LINK, (found: string) => {
            const trailing = found.match(TRAILING_PUNCTUATION)?.[0] ?? ""
            const url = trailing ? found.slice(0, -trailing.length) : found
            return keep(anchor(/^www\./i.test(url) ? `https://${url}` : url, url, false)) + trailing
        })
        .replace(CUSTOM_EMOJI, (found: string, name: string) => {
            const url = customEmojiUrl(name)
            return url ? keep(`<img src="${escapeHtml(url)}" alt="${escapeHtml(found)}" title="${escapeHtml(found)}" class="inline-block h-[1.35em] w-[1.35em] object-contain align-text-bottom">`) : found
        })

    const inline = (escaped: string) => decorate(EMPHASIS_RULES.reduce((result, [pattern, tag]) => result.replace(pattern, `$1<${tag}>$2</${tag}>`), escaped))

    const lines: string[] = []
    let quoted: string[] = []
    const closeQuote = () => {
        if (quoted.length) {
            lines.push(`<blockquote class="${style.quote}">${quoted.join("\n")}</blockquote>\u0002`)
            quoted = []
        }
    }

    for (const line of escapeHtml(shielded).split("\n")) {
        if (QUOTE_LINE.test(line)) {
            quoted.push(inline(line.replace(QUOTE_LINE, "")))
            continue
        }
        closeQuote()
        if (RULE_LINE.test(line)) {
            lines.push(`\u0002<hr class="${style.rule}">\u0002`)
            continue
        }
        const heading = HEADING_LINE.exec(line)
        if (heading) {
            lines.push(`<span class="${style.heading}">${inline(heading[2])}</span>`)
            continue
        }
        const item = LIST_LINE.exec(line)
        if (item) {
            const level = Math.min(Math.ceil(item[1].replace(/\t/g, "    ").length / 4), MAX_LIST_LEVEL)
            const marker = /^\d/.test(item[2]) ? item[2] : "•"
            lines.push(`<span class="${style.item}" style="margin-left: ${level * 1.25}em"><span class="${style.marker}">${marker}</span><span>${inline(item[3])}</span></span>\u0002`)
            continue
        }
        lines.push(inline(line))
    }
    closeQuote()

    return lines
        .join("\n")
        .replace(/\n?\u0002\n?/g, "")
        .replace(PLACEHOLDER, (_match, index: string) => kept[Number(index)])
}
