const keys = new Map<string, string>()

export const clearMessageKeys = () => keys.clear()

export function createMessageKey(purpose: "reply" | "schedule") {
    return {
        keyFor(...parts: unknown[]): string {
            const message = JSON.stringify([purpose, ...parts])
            const key = keys.get(message) ?? crypto.randomUUID()
            keys.set(message, key)
            return key
        },
        forget(place: string) {
            const start = `${JSON.stringify([purpose, place]).slice(0, -1)},`
            ;[...keys.keys()].filter((message) => message.startsWith(start)).forEach((message) => keys.delete(message))
        },
        clear(sentKey: string) {
            keys.forEach((key, message) => key === sentKey && keys.delete(message))
        },
    }
}
