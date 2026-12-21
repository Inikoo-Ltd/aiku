const keys = new Map<string, string>()

/** On a shared machine nobody inherits the last person's unanswered messages. */
export const clearMessageKeys = () => keys.clear()

/**
 * One key per message: trying the same message again reuses it, so aiku and Slack keep it once; another message gets its
 * own. The keys outlive the box, because the text and files of a message without an answer do too.
 */
export const useMessageKey = (purpose: "send" | "schedule") => ({
    keyFor: (...parts: unknown[]): string => {
        const message = JSON.stringify([purpose, ...parts])
        const key = keys.get(message) ?? crypto.randomUUID()
        keys.set(message, key)
        return key
    },
    clear: (sentKey: string) => keys.forEach((key, message) => key === sentKey && keys.delete(message)),
})
