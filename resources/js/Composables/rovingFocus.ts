export interface RovingKeys {
    next: string
    previous: string
}

export const focusIndexFor = (key: string, index: number, count: number, keys: RovingKeys): number | null => {
    if (index < 0 || count === 0) {
        return null
    }
    switch (key) {
        case keys.next:
            return (index + 1) % count
        case keys.previous:
            return (index - 1 + count) % count
        case "Home":
            return 0
        case "End":
            return count - 1
        default:
            return null
    }
}

export const moveFocus = (event: KeyboardEvent, items: HTMLElement[], keys: RovingKeys): void => {
    const target = focusIndexFor(event.key, items.findIndex((item) => item === event.target), items.length, keys)
    if (target !== null) {
        event.preventDefault()
        items.at(target)?.focus()
    }
}
