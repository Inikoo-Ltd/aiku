/*
 * Author: Yudhistira Arya Rajasa Wijaya
 * Created on: 2026-12-29
 * Github: https://github.com/YudhistiraA
 * Copyright: 2026
 */

export interface ChipRules {
    allowDuplicate?: boolean
    max?: number | null
}

export const isChipLimitReached = (values: string[] | null | undefined, max: number | null | undefined): boolean =>
    !!max && (values?.length ?? 0) >= max

export const withChip = (values: string[] | null | undefined, text: string | null | undefined, rules: ChipRules = {}): string[] | null => {
    const current = values ? [...values] : []
    if (!text || !text.trim().length || isChipLimitReached(current, rules.max)) {
        return null
    }
    if (rules.allowDuplicate === false && current.includes(text)) {
        return null
    }

    return [...current, text]
}

export const withPastedChips = (values: string[] | null | undefined, pasted: string, separator: string, rules: ChipRules = {}): string[] => {
    const current = values ? [...values] : []
    const unescaped = separator.replace("\\n", "\n").replace("\\r", "\r").replace("\\t", "\t")
    const added = pasted.split(unescaped).filter((value) => value.trim().length && (rules.allowDuplicate !== false || !current.includes(value)))
    const room = rules.max ? Math.max(0, rules.max - current.length) : added.length

    return [...current, ...added.slice(0, room)]
}

export const withoutChipAt = (values: string[] | null | undefined, index: number): string[] => (values ?? []).filter((_, position) => position !== index)
