type DeskNode = {
    type: string
    text?: string
    marks?: { type: string; attrs?: Record<string, any> }[]
    attrs?: Record<string, any>
    content?: DeskNode[]
}

const MARKERS: [string, string][] = [
    ["code", "`"],
    ["bold", "*"],
    ["italic", "_"],
    ["strike", "~"],
]

const bare = (value: string) => value.replace(/^(https?:\/\/|mailto:)/i, "").replace(/^www\./i, "").replace(/\/$/, "").toLowerCase()

const sameAsHref = (text: string, href: string) => text === href || bare(text) === bare(href)

const SEPARATOR = "\uE000"

const WEB_ADDRESS = /^https?:\/\/[^\s<>"]+$/
const LABELLED_LINK = /\[([^[\]\n]+)\]\((https?:\/\/[^\s()<>"]+)\)/g

const labelledLink = (text: string, href: string): string | null => {
    const address = href.replace(/\(/g, "%28").replace(/\)/g, "%29").replace(/^https?:/i, (scheme) => scheme.toLowerCase())
    const [, lead, core, trail] = text.replace(/[[\]]+/g, "").match(/^(\s*)([\s\S]*?)(\s*)$/) ?? ["", "", "", ""]
    return core && WEB_ADDRESS.test(address) ? `${lead}[${core}](${address})${trail}` : null
}

export type MentionMode = boolean | "verba"

const mention = (node: DeskNode, tokens: MentionMode): string => {
    const char = node.attrs?.mentionSuggestionChar === "#" ? "#" : "@"
    const id = String(node.attrs?.id ?? "")
    if (tokens === "verba") return char === "@" ? `<@${id}>` : `${char}${node.attrs?.label ?? id}`
    if (!tokens) return `${char}${node.attrs?.label ?? id}`
    return SEPARATOR + (id.startsWith("!") ? id : char + id) + SEPARATOR
}

const clean = (text: string, tokens: MentionMode): string => (tokens === true ? text.replaceAll(SEPARATOR, "") : text)

const inline = (nodes: DeskNode[] = [], tokens: MentionMode = false, labelled = false): string =>
    nodes
        .map((node) => {
            if (node.type === "hardBreak") return "\n"
            if (node.type === "mention") return mention(node, tokens)
            const text = clean(node.text ?? "", tokens)
            const href = node.marks?.find((mark) => mark.type === "link")?.attrs?.href as string | undefined
            const shown = href && !sameAsHref(text.trim(), href) ? ((labelled ? labelledLink(text, href) : null) ?? `${text} (${href})`) : text
            const names = (node.marks ?? []).map((mark) => mark.type)
            const markers = MARKERS.filter(([name]) => names.includes(name)).map(([, marker]) => marker)
            if (!markers.length) return shown
            const [, lead, core, trail] = shown.match(/^(\s*)([\s\S]*?)(\s*)$/) ?? ["", "", shown, ""]
            if (!core) return shown
            return lead + markers.join("") + core + [...markers].reverse().join("") + trail
        })
        .join("")

const list = (node: DeskNode, tokens: MentionMode, labelled: boolean, depth = 0): string[] =>
    (node.content ?? []).flatMap((item, position) => {
        const prefix = "    ".repeat(depth) + (node.type === "bulletList" ? "• " : `${(node.attrs?.start ?? 1) + position}. `)
        return (item.content ?? []).flatMap((child, index) => {
            if (child.type === "bulletList" || child.type === "orderedList") return list(child, tokens, labelled, depth + 1)
            return [(index === 0 ? prefix : "    ".repeat(depth + 1)) + inline(child.content, tokens, labelled)]
        })
    })

const block = (node: DeskNode, tokens: MentionMode, labelled: boolean): string[] => {
    if (node.type === "bulletList" || node.type === "orderedList") return list(node, tokens, labelled)
    if (node.type === "codeBlock") return ["```\n" + (node.content ?? []).map((child) => clean(child.text ?? "", tokens)).join("") + "\n```"]
    if (node.type === "blockquote") return (node.content ?? []).flatMap((child) => block(child, tokens, labelled)).flatMap((line) => line.split("\n")).map((line) => `> ${line}`)
    return [inline(node.content, tokens, labelled)]
}

export const deskDocToSlackText = (doc: DeskNode, tokens: MentionMode = false, labelled = false): string => (doc.content ?? []).flatMap((node) => block(node, tokens, labelled)).join("\n").replace(/\s+$/, "")

export const mentionsEveryone = (text: string): boolean => text.includes(`${SEPARATOR}!here${SEPARATOR}`) || text.includes(`${SEPARATOR}!channel${SEPARATOR}`)

const MENTION_TOKEN = /^(@U[A-Z0-9]{2,20}|@\d{1,10}|#C[A-Z0-9]{2,20}|!here|!channel)$/

/** Verba text v1 as the box holds it: every <@id> becomes a mention chip (.ai/rules/verba-text.md). */
export const verbaTextToBox = (text: string): string => text.replace(/<@(\d{1,10})>/g, (_, id: string) => `${SEPARATOR}@${id}${SEPARATOR}`)

type DeskLabels = Record<string, string>

/** A stored Slack message as the box holds it: entities undone, and a mention that can be a chip written as one; anything else stays as Slack had it. */
export const slackTextToBox = (stored: string, people: { id: string }[] = [], channels: { id: string }[] = []): string => {
    const known = new Set([...people.map((person) => (person.id.startsWith("!") ? person.id : `@${person.id}`)), ...channels.map((channel) => `#${channel.id}`)])
    return stored
        .split(/(<[^<>]*>)/)
        .map((part, index) => {
            if (index % 2) {
                const code = part.slice(1, -1)
                return MENTION_TOKEN.test(code) && known.has(code) ? SEPARATOR + code + SEPARATOR : part
            }
            return part.replaceAll("&lt;", "<").replaceAll("&gt;", ">").replaceAll("&amp;", "&")
        })
        .join("")
}

/** The editor's paragraphs for a box text: chips become mention nodes, labelled from the people and channels the box knows. */
const STYLED = /`([^`\n]+)`|\*([^*\s](?:[^*\n]*[^*\s])?)\*(?![\w*])|_([^_\s](?:[^_\n]*[^_\s])?)_(?![\w_])|~([^~\s](?:[^~\n]*[^~\s])?)~(?![\w~])/g
const STYLED_MARKS = ["code", "bold", "italic", "strike"]

const canOpenStyle = (text: string, at: number): boolean => {
    const marker = text.charAt(at)
    const before = text.charAt(at - 1)
    return marker === "`" || (before !== marker && !/\w/.test(before))
}

const styledMatches = (text: string): RegExpExecArray[] => {
    const pattern = new RegExp(STYLED)
    const matches: RegExpExecArray[] = []
    let match: RegExpExecArray | null
    while ((match = pattern.exec(text))) {
        if (canOpenStyle(text, match.index)) matches.push(match)
        else pattern.lastIndex = match.index + 1
    }
    return matches
}

const styledText = (text: string, marks: { type: string }[] = []): DeskNode[] => {
    const nodes: DeskNode[] = []
    let from = 0
    for (const match of styledMatches(text)) {
        const at = STYLED_MARKS[[1, 2, 3, 4].findIndex((group) => match[group] !== undefined)]
        if (match.index > from) nodes.push({ type: "text", text: text.slice(from, match.index), ...(marks.length ? { marks } : {}) })
        nodes.push(...(at === "code" ? [{ type: "text", text: match[1], marks: [...marks, { type: at }] }] : styledText(match[[1, 2, 3, 4][STYLED_MARKS.indexOf(at)]], [...marks, { type: at }])))
        from = match.index + match[0].length
    }
    if (from < text.length) nodes.push({ type: "text", text: text.slice(from), ...(marks.length ? { marks } : {}) })
    return nodes
}

export const boxTextToDoc = (text: string, people: { id: string; label: string }[] = [], channels: { id: string; label: string }[] = [], styled = false, labelled = false) => {
    const labels: DeskLabels = {}
    people.forEach((person) => (labels[person.id.startsWith("!") ? person.id : `@${person.id}`] = person.label))
    channels.forEach((channel) => (labels[`#${channel.id}`] = channel.label))

    const plain = (part: string): DeskNode[] => (styled ? styledText(part) : [{ type: "text", text: part }])
    const written = (part: string): DeskNode[] =>
        labelled
            ? part.split(LABELLED_LINK).flatMap((piece, index, pieces) => {
                if (index % 3 === 1) return [{ type: "text", text: piece, marks: [{ type: "link", attrs: { href: pieces[index + 1] } }] }]
                return index % 3 === 0 && piece ? plain(piece) : []
            })
            : plain(part)

    const paragraph = (line: string): DeskNode => ({
        type: "paragraph",
        content: line
            .split(new RegExp(`${SEPARATOR}([^${SEPARATOR}]*)${SEPARATOR}`))
            .flatMap((part, index) => {
                if (!part) return []
                if (index % 2 === 0 || !MENTION_TOKEN.test(part)) return written(part)
                const id = part.startsWith("!") ? part : part.slice(1)
                return [{ type: "mention", attrs: { id, label: labels[part] ?? id, mentionSuggestionChar: part[0] === "#" ? "#" : "@" } }]
            }),
    })

    const lines = text.split("\n")
    return styled ? styledBlocks(lines, paragraph) : lines.map(paragraph)
}

const LIST_ITEM = /^(• |(\d+)\. )/
const INDENT = "    "

const styledBlocks = (lines: string[], paragraph: (line: string) => DeskNode): DeskNode[] => {
    const blocks: DeskNode[] = []
    let at = 0
    while (at < lines.length) {
        const line = lines[at]
        if (line === "```") {
            const end = lines.indexOf("```", at + 1)
            if (end !== -1) {
                const code = lines.slice(at + 1, end).join("\n")
                blocks.push({ type: "codeBlock", content: code ? [{ type: "text", text: code }] : [] })
                at = end + 1
                continue
            }
        }
        if (line.startsWith("> ") || line === ">") {
            const quoted: string[] = []
            while (at < lines.length && (lines[at].startsWith("> ") || lines[at] === ">")) quoted.push(lines[at++].replace(/^> ?/, ""))
            blocks.push({ type: "blockquote", content: styledBlocks(quoted, paragraph) })
            continue
        }
        if (LIST_ITEM.test(line)) {
            const [node, next] = styledList(lines, at, 0, paragraph)
            blocks.push(node)
            at = next
            continue
        }
        blocks.push(paragraph(line))
        at++
    }
    return blocks
}

const styledList = (lines: string[], from: number, depth: number, paragraph: (line: string) => DeskNode): [DeskNode, number] => {
    const own = INDENT.repeat(depth)
    const first = lines[from].slice(own.length).match(LIST_ITEM)!
    const ordered = first[2] !== undefined
    const items: DeskNode[] = []
    let at = from
    while (at < lines.length) {
        const line = lines[at]
        if (!line.startsWith(own)) break
        const marker = line.slice(own.length).match(LIST_ITEM)
        if (!marker || (marker[2] !== undefined) !== ordered) break
        const item: DeskNode = { type: "listItem", content: [paragraph(line.slice(own.length + marker[0].length))] }
        at++
        const inner = own + INDENT
        while (at < lines.length && lines[at].startsWith(inner)) {
            if (LIST_ITEM.test(lines[at].slice(inner.length))) {
                const [nested, next] = styledList(lines, at, depth + 1, paragraph)
                item.content!.push(nested)
                at = next
            } else {
                item.content!.push(paragraph(lines[at].slice(inner.length)))
                at++
            }
        }
        items.push(item)
    }
    return [ordered ? { type: "orderedList", attrs: { start: Number(first[2]) }, content: items } : { type: "bulletList", content: items }, at]
}
