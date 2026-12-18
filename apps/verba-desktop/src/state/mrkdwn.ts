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

function formatInline(escaped: string, options: RenderOptions = {}): string {
    const formatted = escaped
        .replace(urlPattern, (url) => `<a href="${url}" data-external="1">${url}</a>`)
        .replace(/`([^`\n]+)`/g, "<code>$1</code>")
        .replace(/(^|[\s(>])\*([^*\n]+)\*(?=[\s).,!?:;<]|$)/g, "$1<strong>$2</strong>")
        .replace(/(^|[\s(>])_([^_\n]+)_(?=[\s).,!?:;<]|$)/g, "$1<em>$2</em>")
        .replace(/(^|[\s(>])~([^~\n]+)~(?=[\s).,!?:;<]|$)/g, "$1<del>$2</del>")
    if (options.plainMentions) {
        return formatted
    }
    const linked = linkMentions(formatted, options)
    return options.linkedOnly ? linked : linked.replace(/(^|\s)@([\p{L}\p{N}._-]+)/gu, "$1<span class=\"mention\">@$2</span>")
}

export function renderMrkdwn(text: string, options: RenderOptions = {}): string {
    const blocks = text.split(/```/)
    return blocks
        .map((block, index) => {
            if (index % 2 === 1) {
                return `<pre>${escapeHtml(block.replace(/^\n/, ""))}</pre>`
            }
            return block
                .split("\n")
                .map((line) => {
                    const quoted = /^(&gt;|>)\s?/.test(line)
                    const content = formatInline(escapeHtml(quoted ? line.replace(/^>\s?/, "") : line), options)
                    return quoted ? `<blockquote>${content}</blockquote>` : content
                })
                .join("\n")
                .replace(/<\/blockquote>\n<blockquote>/g, "\n")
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
    elements?: SlackNode[]
    children?: SlackNode[]
    nodes?: SlackNode[]
}

function slackNodeText(node: SlackNode): string {
    const children = node.elements ?? node.children ?? node.nodes
    if (children) {
        const joined = children.map(slackNodeText).join("")
        return node.type && /quote|preformatted|section|list/.test(node.type) && joined ? `${joined}\n` : joined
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
