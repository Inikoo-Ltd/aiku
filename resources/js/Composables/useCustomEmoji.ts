/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 17 Dec 2026 18:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

import axios from "axios"
import { reactive } from "vue"

/**
 * The custom emoji of Verba: the Slack workspace's own (slack true) and the ones made in Verba, which Slack does not know.
 * A message or reaction holds a custom one as ":name:". Loaded once per tab and again after a change.
 */
export type CustomEmoji = { name: string, url: string, slack: boolean, by: number | null }

type Listing = { data: CustomEmoji[], removed: Record<string, string>, can_add: boolean, can_remove_any: boolean }

export const customEmoji = reactive({
    list: [] as CustomEmoji[],
    byName: new Map<string, CustomEmoji>(),
    removed: {} as Record<string, string>,
    canAdd: false,
    canRemoveAny: false,
    isLoaded: false,
})

const FRESH_FOR_MS = 5 * 60 * 1000
const RETRY_AFTER_MS = 60 * 1000

let loading: Promise<void> | null = null
let startedAt = 0
let latestLoad = 0
let shownFingerprint = ""

/**
 * Reads the list once, again after FRESH_FOR_MS (so colleagues' new emoji turn up without a reload), and at once when
 * again is true; a failed read waits RETRY_AFTER_MS, so typing never sends a request per key.
 */
export function loadCustomEmoji(again = false): Promise<void> {
    const age = Date.now() - startedAt
    if (loading && !again && age < (customEmoji.isLoaded ? FRESH_FOR_MS : RETRY_AFTER_MS)) {
        return loading
    }
    startedAt = Date.now()
    const thisLoad = ++latestLoad
    loading = Promise.resolve()
        .then(() => axios.get<Listing>(route("grp.chat.staff.custom_emojis.index")))
        .then(({ data }) => {
            const fingerprint = JSON.stringify([data.data, data.removed, data.can_add, data.can_remove_any])
            if (thisLoad !== latestLoad || fingerprint === shownFingerprint) {
                return
            }
            shownFingerprint = fingerprint
            customEmoji.list = data.data
            customEmoji.byName = new Map(data.data.map((emoji) => [emoji.name, emoji]))
            customEmoji.removed = data.removed ?? {}
            customEmoji.canAdd = data.can_add
            customEmoji.canRemoveAny = data.can_remove_any
            customEmoji.isLoaded = true
        })
        .catch(() => undefined)
    return loading
}

export const CUSTOM_EMOJI_CODE = /^:([a-z0-9][a-z0-9_+'-]*):$/

/** The name in ":name:", or null for anything else (a Unicode emoji). */
export const customEmojiName = (emoji: string): string | null => CUSTOM_EMOJI_CODE.exec(emoji)?.[1] ?? null

/** The image of a custom emoji in a message or reaction, removed ones included, so old messages keep it. */
export const customEmojiUrl = (name: string): string | null => {
    const url = customEmoji.byName.get(name)?.url ?? customEmoji.removed[name] ?? null
    if (url === null && customEmoji.isLoaded && /[a-z]/.test(name)) {
        void loadCustomEmoji()
    }
    return url
}

export const mayRemoveCustomEmoji = (emoji: CustomEmoji, userId: number | null | undefined) =>
    !emoji.slack && (customEmoji.canRemoveAny || (!!userId && emoji.by === userId))

/** The custom emoji a box may offer: in a Slack conversation only Slack's own, since Slack would show the others as text. */
export const pickableCustomEmoji = (slackOnly = false) => (slackOnly ? customEmoji.list.filter((emoji) => emoji.slack) : customEmoji.list)

export async function addCustomEmoji(name: string, image: File): Promise<CustomEmoji | null> {
    const form = new FormData()
    form.append("name", name)
    form.append("image", image)
    await axios.post(route("grp.chat.staff.custom_emojis.store"), form, { headers: { "Content-Type": "multipart/form-data" } })
    await loadCustomEmoji(true)
    return customEmoji.byName.get(name.replace(/:/g, "").trim().toLowerCase()) ?? null
}

export async function removeCustomEmoji(name: string): Promise<void> {
    await axios.delete(route("grp.chat.staff.custom_emojis.destroy", name))
    await loadCustomEmoji(true)
}
