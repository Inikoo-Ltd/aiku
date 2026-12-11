export function replaceText(element: HTMLTextAreaElement, start: number, end: number, text: string, selectFrom = start + text.length, selectTo = selectFrom) {
    element.focus()
    element.setSelectionRange(start, end)
    const typed = text === element.value.slice(start, end) || document.execCommand("insertText", false, text)
    if (!typed) {
        element.setRangeText(text, start, end, "end")
        element.dispatchEvent(new Event("input", { bubbles: true }))
    }
    element.setSelectionRange(selectFrom, selectTo)
}
