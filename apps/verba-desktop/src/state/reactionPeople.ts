import { localeTag, t, tp } from "../i18n"

export interface ReactionGroup {
    key: string
    emoji: string
    count: number
    people: string[]
}

const SHOWN_IN_HINT = 6

export function namesOf(group: ReactionGroup): string {
    const shown = group.people.slice(0, SHOWN_IN_HINT)
    const others = group.count - shown.length
    if (!shown.length) {
        return tp(":count person", ":count people", group.count)
    }
    const parts = others > 0 ? [...shown, tp(":count other", ":count others", others)] : shown
    return new Intl.ListFormat(localeTag(), { style: "long", type: "conjunction" }).format(parts)
}

export const hintOf = (group: ReactionGroup) => t(":names reacted with :emoji", { names: namesOf(group), emoji: group.emoji })
