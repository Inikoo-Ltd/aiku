export function t(text: string, replacements: Record<string, string | number> = {}) {
    return Object.entries(replacements).reduce((sentence, [name, value]) => sentence.replaceAll(`:${name}`, String(value)), text)
}

const timeFormat = new Intl.DateTimeFormat("en-GB", { hour: "2-digit", minute: "2-digit" })
const exactTimeFormat = new Intl.DateTimeFormat("en-GB", { hour: "2-digit", minute: "2-digit", second: "2-digit" })
const dayFormat = new Intl.DateTimeFormat("en-GB", { day: "numeric", month: "short" })

export const timeOf = (iso: string) => timeFormat.format(new Date(iso))
export const exactTimeOf = (iso: string) => exactTimeFormat.format(new Date(iso))
export const dayOf = (iso: string) => dayFormat.format(new Date(iso))
