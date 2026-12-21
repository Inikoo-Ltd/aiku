export function createMessageKey() {
    let claimed: { message: string, key: string } | null = null
    return {
        keyFor(...parts: unknown[]): string {
            const message = JSON.stringify(parts)
            if (claimed?.message !== message) {
                claimed = { message, key: crypto.randomUUID() }
            }
            return claimed.key
        },
        clear() {
            claimed = null
        },
    }
}
