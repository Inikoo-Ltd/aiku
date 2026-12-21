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
    /** Text put back in the box keeps the key it was sent with. */
    remember: (key: string, ...parts: unknown[]) => {
        keys.set(JSON.stringify([purpose, ...parts]), key)
    },
    /** Emptying the box by hand ends that message: the same words typed again are a new one. */
    forget: (...place: unknown[]) => {
        const start = JSON.stringify([purpose, ...place]).slice(0, -1) + ","
        ;[...keys.keys()].filter((message) => message.startsWith(start)).forEach((message) => keys.delete(message))
    },
    clear: (sentKey: string) => keys.forEach((key, message) => key === sentKey && keys.delete(message)),
})
