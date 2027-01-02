const escapeHtml = (value: string): string =>
    value.replace(/[&<>"']/g, (char) => ({
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#39;",
    }[char] as string))

export const highlightSearchMatch = (text?: string | null, query?: string | null): string => {
    const safe = escapeHtml(text ?? "")
    const words = (query ?? "").toLowerCase().split(/[^\p{L}\p{N}]+/u).filter(Boolean)
    if (!words.length) {
        return safe
    }
    const alternatives = words.sort((a, b) => b.length - a.length).join("|")
    const wordStart = new RegExp(`(^|[^\\p{L}\\p{N}&#])(${alternatives})`, "giu")

    return safe.replace(wordStart, '$1<mark class="lb-search-highlight">$2</mark>')
}
