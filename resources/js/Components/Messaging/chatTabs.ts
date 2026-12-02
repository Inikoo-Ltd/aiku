/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

export const MAX_CHATS_UP = 3

/**
 * How many chats fit side by side and still leave part of the page free.
 */
export const chatsThatFit = (space: number, width: number, gap: number, keepFree: number): number =>
    Math.min(MAX_CHATS_UP, Math.max(1, Math.floor((space - keepFree + gap) / (width + gap))))

/**
 * Distance of each chat from the right edge: above its own tab, moved just enough not to cover another or leave the
 * space between minRight and maxRight. Centres are measured from the same edge, in any order.
 */
export const placeChats = (centres: { ulid: string; fromRight: number }[], width: number, gap: number, minRight: number, maxRight: number): Record<string, number> => {
    const sorted = [...centres].sort((a, b) => a.fromRight - b.fromRight)
    const rights: number[] = []
    sorted.forEach(({ fromRight }, index) => {
        rights.push(Math.max(minRight, fromRight - width / 2, index ? rights[index - 1] + width + gap : minRight))
    })
    for (let index = rights.length - 1, limit = maxRight; index >= 0; index--) {
        rights[index] = Math.max(minRight, Math.min(rights[index], limit))
        limit = rights[index] - width - gap
    }
    return Object.fromEntries(sorted.map(({ ulid }, index) => [ulid, rights[index]]))
}
