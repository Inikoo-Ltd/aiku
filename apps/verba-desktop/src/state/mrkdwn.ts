const htmlEscapes: Record<string, string> = { "&": "&amp;", "<": "&lt;", ">": "&gt;", "\"": "&quot;", "'": "&#39;" }

const escapeHtml = (text: string) => text.replace(/[&<>"']/g, (character) => htmlEscapes[character])

const urlPattern = /\bhttps?:\/\/[^\s<]+[^\s<.,;:!?)\]'"]/g

export type Mention = { name: string, userId: number }

type RenderOptions = { mentions?: Mention[], myId?: number, plainMentions?: boolean, linkedOnly?: boolean }

const escapeForPattern = (text: string) => text.replace(/[.*+?^${}()|[\]\\]/g, "\\$&")

function linkMentions(escaped: string, options: RenderOptions): string {
    const mentions = [...(options.mentions ?? [])].sort((first, second) => second.name.length - first.name.length)
    return mentions.reduce((result, mention) => {
        const pattern = new RegExp(`(^|[\\s(])@${escapeForPattern(escapeHtml(mention.name))}(?![\\p{L}\\p{N}])`, "gu")
        const own = mention.userId === options.myId ? " mention-me" : ""
        return result.replace(pattern, (_match, before: string) => `${before}<button type="button" class="mention${own}" data-user-id="${mention.userId}">@${escapeHtml(mention.name)}</button>`)
    }, escaped)
}

const markdownLinkPattern = /\[([^\]\n]+)\]\((https?:\/\/[^\s<)]+)\)/g

const emphasisEnd = "(?=[\\s).,!?:;<]|$)"

const emphasisRules: [RegExp, string][] = [
    [new RegExp(`(^|[\\s(])\\*\\*(?=\\S)([^\\n]*?\\S)\\*\\*${emphasisEnd}`, "g"), "strong"],
    [new RegExp(`(^|[\\s(])__(?=\\S)([^\\n]*?\\S)__${emphasisEnd}`, "g"), "strong"],
    [new RegExp(`(^|[\\s(])~~(?=\\S)([^\\n]*?\\S)~~${emphasisEnd}`, "g"), "del"],
    [new RegExp(`(^|[\\s(>])\\*([^*\\n]+)\\*${emphasisEnd}`, "g"), "strong"],
    [new RegExp(`(^|[\\s(>])_([^_\\n]+)_${emphasisEnd}`, "g"), "em"],
    [new RegExp(`(^|[\\s(>])~([^~\\n]+)~${emphasisEnd}`, "g"), "del"],
]

const placeholderPattern = /\u0000(\d+)\u0000/g

function formatInline(escaped: string, options: RenderOptions = {}): string {
    const kept: string[] = []
    const keep = (html: string) => `\u0000${kept.push(html) - 1}\u0000`
    const shielded = escaped
        .replace(/`([^`\n]+)`/g, (_match, code: string) => keep(`<code>${code}</code>`))
        .replace(markdownLinkPattern, (_match, label: string, url: string) => keep(`<a href="${url}" title="${url}" data-external="1">${label}</a>`))
        .replace(urlPattern, (url) => keep(`<a href="${url}" data-external="1">${url}</a>`))
    const formatted = emphasisRules.reduce((result, [pattern, tag]) => result.replace(pattern, `$1<${tag}>$2</${tag}>`), shielded)
    const withMentions = options.plainMentions
        ? formatted
        : options.linkedOnly
            ? linkMentions(formatted, options)
            : linkMentions(formatted, options).replace(/(^|\s)@([\p{L}\p{N}._-]+)/gu, "$1<span class=\"mention\">@$2</span>")
    return withMentions.replace(placeholderPattern, (_match, index: string) => kept[Number(index)])
}

function formatLine(line: string, options: RenderOptions): string {
    const quoted = /^>\s?/.test(line)
    if (quoted) {
        return `<blockquote>${formatInline(escapeHtml(line.replace(/^>\s?/, "")), options)}</blockquote>`
    }
    if (/^\s{0,3}([-*_])(\s*\1){2,}\s*$/.test(line)) {
        return "<hr class=\"md-rule\">"
    }
    const heading = /^\s{0,3}(#{1,6})\s+(.+?)\s*#*\s*$/.exec(line)
    if (heading) {
        return `<span class="md-heading md-h${heading[1].length}">${formatInline(escapeHtml(heading[2]), options)}</span>`
    }
    const bullet = /^(\s*)[-*+]\s+(.*)$/.exec(line)
    if (bullet) {
        return `${bullet[1]}<span class="md-bullet">•</span> ${formatInline(escapeHtml(bullet[2]), options)}`
    }
    const numbered = /^(\s*)(\d{1,9}[.)])\s+(.*)$/.exec(line)
    if (numbered) {
        return `${numbered[1]}<span class="md-bullet md-number">${numbered[2]}</span> ${formatInline(escapeHtml(numbered[3]), options)}`
    }
    return formatInline(escapeHtml(line), options)
}

export function renderMrkdwn(text: string, options: RenderOptions = {}): string {
    const blocks = text.replace(/\u0000/g, "").split(/```/)
    return blocks
        .map((block, index) => {
            if (index % 2 === 1) {
                return `<pre>${escapeHtml(block.replace(/^\n/, ""))}</pre>`
            }
            return block
                .split("\n")
                .map((line) => formatLine(line, options))
                .join("\n")
                .replace(/<\/blockquote>\n<blockquote>/g, "\n")
                .replace(/\n?<hr class="md-rule">\n?/g, "<hr class=\"md-rule\">")
        })
        .join("")
}

interface SlackNode {
    type?: string
    text?: string
    name?: string
    unicode?: string
    url?: string
    label?: string
    user_name?: string
    user_id?: number | null
    channel_name?: string
    range?: string
    elements?: SlackNode[]
    children?: SlackNode[]
    items?: SlackNode[][]
    ordered?: boolean
    start?: number
    nodes?: SlackNode[]
}

function slackNodeText(node: SlackNode): string {
    if (node.type === "list" && Array.isArray(node.items)) {
        const first = node.start ?? 1
        return node.items.map((item, index) => `${node.ordered ? `${first + index}.` : "•"} ${item.map(slackNodeText).join("").trim()}\n`).join("")
    }
    if (node.type === "br") {
        return "\n"
    }
    if (node.type === "pre") {
        return `${node.text ?? ""}\n`
    }
    const children = node.elements ?? node.children ?? node.nodes
    if (children) {
        const joined = children.map(slackNodeText).join("")
        return node.type && /quote|preformatted|section|list|paragraph|header|context/.test(node.type) && joined ? `${joined}\n` : joined
    }
    if (node.type === "emoji") {
        if (node.unicode && !/^[0-9a-f]+(-[0-9a-f]+)*$/i.test(node.unicode)) {
            return node.unicode
        }
        const codes = (node.unicode ?? "").split("-").map((code) => parseInt(code, 16))
        return codes.length && codes.every((code) => Number.isInteger(code) && code >= 0 && code <= 0x10ffff) ? String.fromCodePoint(...codes) : `:${node.name}:`
    }
    if (node.type === "user") {
        return `@${namePerson(node.user_id, node.user_name ?? node.name ?? node.label ?? "someone")}`
    }
    if (node.type === "channel") {
        return `#${node.channel_name ?? node.name ?? "channel"}`
    }
    if (node.type === "link") {
        return node.text || node.label || node.url || ""
    }
    return node.text ?? ""
}

let namePerson: (userId: number | null | undefined, name: string) => string = (_userId, name) => name

export function namedPerson(userId: number | string | null | undefined, name: string): string {
    const id = Number(userId)
    return Number.isInteger(id) && id > 0 ? namePerson(id, name) : name
}

export function setPersonNamer(namer: (userId: number | null | undefined, name: string) => string) {
    namePerson = namer
}

export function slackNodesText(nodes: unknown[] | null | undefined): string {
    return (nodes ?? []).map((node) => slackNodeText(node as SlackNode)).join("").replace(/\n{3,}/g, "\n\n").trim()
}

export function callsEveryoneIn(nodes: unknown[] | null | undefined): boolean {
    return (nodes ?? []).some((item) => {
        const node = item as SlackNode
        return (node.type === "broadcast" && (node.range === "here" || node.range === "channel")) || callsEveryoneIn(node.elements ?? node.children ?? node.nodes)
    })
}

export function mentionsIn(nodes: unknown[] | null | undefined): Mention[] {
    const found: Mention[] = []
    const visit = (node: SlackNode) => {
        if (node.type === "user" && typeof node.user_id === "number") {
            const name = node.user_name ?? node.name ?? node.label
            if (name && !found.some((mention) => mention.userId === node.user_id && mention.name === name)) {
                found.push({ name, userId: node.user_id })
            }
        }
        for (const child of node.elements ?? node.children ?? node.nodes ?? []) {
            visit(child)
        }
    }
    for (const node of nodes ?? []) {
        visit(node as SlackNode)
    }
    return found
}
