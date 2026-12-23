const extension = /\s*(?:;?\s*(?:ext(?:ensio)?n?|x|int|anexo|доб)[.:=\s]*|[#~,;]+\s*)\d{1,7}#?\s*$/iu

const secondNumber = /\s*[,;/|].*$/su

const countDigits = (value: string): number => value.replace(/\D/g, "").length

const cutAfterNumber = (value: string, tail: RegExp, minimumDigits: number): string => {
    const start = value.search(tail)

    return start >= 0 && countDigits(value.slice(0, start)) >= minimumDigits ? value.slice(0, start) : value
}

const withoutInvalidCharacters = (value: string): string => value.replace(/[^()\-+0-9\s]/g, "")

const withoutRepeatedDialCode = (value: string): string => value.replace(/^\s*\+\d{1,4}\s*(?=\+)/, "")

export const cleanTypedPhone = (value: string): string => withoutRepeatedDialCode(withoutInvalidCharacters(value))

export const cleanPastedPhone = (value: string): string => cleanTypedPhone(cutAfterNumber(cutAfterNumber(value, extension, 6), secondNumber, 8)).trim()

export const cleanStoredPhone = (value?: string | null): string => {
    const cleaned = cleanPastedPhone(value ?? "").replace(/^00(?=[1-9])/, "+")
    if (cleaned.startsWith("+")) {
        return cleaned
    }

    return countDigits(cleaned) >= 6 ? cleaned : ""
}

export const hidesStoredDigits = (stored: string, shown: string): boolean => countDigits(stored.replace(/^\s*00/, "")) > countDigits(shown)

export const cleanPhoneInput = (event: Event): void => {
    const input = event.target
    if (!(input instanceof HTMLInputElement) || !input.classList.contains("vti__phone")) {
        return
    }

    const isTyped = event instanceof InputEvent && event.inputType === "insertText" && event.data?.length === 1
    const isDeleted = event instanceof InputEvent && event.inputType.startsWith("delete")
    const cleaned = isTyped || isDeleted ? cleanTypedPhone(input.value) : cleanPastedPhone(input.value)

    if (cleaned !== input.value) {
        const caretFromEnd = input.value.length - (input.selectionStart ?? input.value.length)
        input.value = cleaned
        const caret = Math.max(0, cleaned.length - caretFromEnd)
        input.setSelectionRange(caret, caret)
    }
}
