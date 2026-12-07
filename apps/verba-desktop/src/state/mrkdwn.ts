const htmlEscapes: Record<string, string> = { "&": "&amp;", "<": "&lt;", ">": "&gt;", "\"": "&quot;", "'": "&#39;" }

const escapeHtml = (text: string) => text.replace(/[&<>"']/g, (character) => htmlEscapes[character])

const urlPattern = /\bhttps?:\/\/[^\s<]+[^\s<.,;:!?)\]'"]/g

function formatInline(escaped: string): string {
    return escaped
        .replace(urlPattern, (url) => `<a href="${url}" data-external="1">${url}</a>`)
        .replace(/`([^`\n]+)`/g, "<code>$1</code>")
        .replace(/(^|[\s(])\*([^*\n]+)\*(?=[\s).,!?:;]|$)/g, "$1<strong>$2</strong>")
        .replace(/(^|[\s(])_([^_\n]+)_(?=[\s).,!?:;]|$)/g, "$1<em>$2</em>")
        .replace(/(^|[\s(])~([^~\n]+)~(?=[\s).,!?:;]|$)/g, "$1<del>$2</del>")
        .replace(/(^|\s)@([\p{L}\p{N}._-]+)/gu, "$1<span class=\"mention\">@$2</span>")
}

export function renderMrkdwn(text: string): string {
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
                    const content = formatInline(escapeHtml(quoted ? line.replace(/^>\s?/, "") : line))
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
        return node.unicode ? String.fromCodePoint(...node.unicode.split("-").map((code) => parseInt(code, 16))) : `:${node.name}:`
    }
    if (node.type === "user") {
        return `@${node.user_name ?? node.name ?? node.label ?? "someone"}`
    }
    if (node.type === "channel") {
        return `#${node.channel_name ?? node.name ?? "channel"}`
    }
    if (node.type === "link") {
        return node.text || node.label || node.url || ""
    }
    return node.text ?? ""
}

export function slackNodesText(nodes: unknown[] | null | undefined): string {
    return (nodes ?? []).map((node) => slackNodeText(node as SlackNode)).join("").replace(/\n{3,}/g, "\n\n").trim()
}
