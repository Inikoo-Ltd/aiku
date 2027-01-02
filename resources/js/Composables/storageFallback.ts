const memoryStorage = (): Storage => {
    const values = new Map<string, string>()

    return {
        get length() {
            return values.size
        },
        key: (index) => [...values.keys()][index] ?? null,
        getItem: (key) => values.get(String(key)) ?? null,
        setItem: (key, value) => {
            values.set(String(key), String(value))
        },
        removeItem: (key) => {
            values.delete(String(key))
        },
        clear: () => values.clear(),
    }
}

const canReadLocalStorage = (target: { localStorage: Storage | null }): boolean => {
    try {
        return !!target.localStorage
    } catch {
        return false
    }
}

export const replaceDeniedLocalStorage = (target: { localStorage: Storage | null }): void => {
    if (!canReadLocalStorage(target)) {
        Object.defineProperty(target, "localStorage", { configurable: true, value: memoryStorage() })
    }
}

if (typeof window !== "undefined") {
    replaceDeniedLocalStorage(window)
}
