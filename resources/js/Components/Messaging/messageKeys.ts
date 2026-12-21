/** One key per message: trying the same message again reuses it, so aiku and Slack keep it once; another message gets its own. */
export const useMessageKey = () => {
    let claimed: { message: string; key: string } | null = null
    return {
        keyFor: (...parts: unknown[]): string => {
            const message = JSON.stringify(parts)
            if (claimed?.message !== message) claimed = { message, key: crypto.randomUUID() }
            return claimed.key
        },
        clear: () => {
            claimed = null
        },
    }
}
