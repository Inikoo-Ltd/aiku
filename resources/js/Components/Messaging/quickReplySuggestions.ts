/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

export type QuickReplyKind = "yes_no" | "open" | "thanks"

const OPEN_QUESTION = new Set([
    "what", "when", "where", "who", "why", "how", "which",
    "que", "cuando", "donde", "quien", "quienes", "porque", "por", "como", "cual", "cuales", "cuanto", "cuanta", "cuantos", "cuantas",
    "co", "kedy", "kde", "kto", "preco", "ako", "ktory", "ktora", "ktore", "kolko",
    "kapan", "dimana", "siapa", "kenapa", "mengapa", "bagaimana", "berapa",
])

const THANKS = /(^|[^\p{L}])(thanks|thank you|thx|gracias|dakujem|vdaka|terima kasih|makasih)(?=$|[^\p{L}])/u

const plain = (text: string) => text.normalize("NFD").replace(/\p{M}/gu, "").toLowerCase().trim()

/**
 * What kind of quick reply fits a message, worked out in the browser from its words: no AI, and the message goes
 * nowhere. A question is told by its question mark, in any language; the words are English, Spanish, Slovak and
 * Indonesian.
 */
export const quickReplyKind = (message: string | null | undefined): QuickReplyKind | null => {
    const text = plain(message ?? "")
    if (/[?？][\s"')\].!\p{Extended_Pictographic}\u{FE0F}]*$/u.test(text)) {
        const question = text.replace(/[^?？]*$/u, "").replace(/[?？]+$/u, "").split(/[.!?？\n]/u).pop() ?? ""
        const words = question.match(/\p{L}+/gu) ?? []
        const asksWhere = words[0] === "di" && words[1] === "mana"
        return asksWhere || OPEN_QUESTION.has(words[0] ?? "") ? "open" : "yes_no"
    }
    return THANKS.test(text) ? "thanks" : null
}

type TextNode = { type: string; text?: unknown; children?: unknown; [key: string]: unknown }

export const textOfSlackNodes = (nodes: TextNode[]): string =>
    nodes.map((node) => (node.type === "text" && typeof node.text === "string" ? node.text : node.type === "br" ? "\n" : Array.isArray(node.children) ? textOfSlackNodes(node.children as TextNode[]) : "")).join("")
