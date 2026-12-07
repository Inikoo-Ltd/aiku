type ReplyLanguage = "en" | "es" | "sk" | "id"

const replies: Record<ReplyLanguage, { question: string[], thanks: string[], other: string[] }> = {
    en: { question: ["Yes", "No", "I'll check"], thanks: ["You're welcome", "No problem"], other: ["Thanks", "OK", "I'll check"] },
    es: { question: ["Sí", "No", "Lo reviso"], thanks: ["De nada", "No hay problema"], other: ["Gracias", "Vale", "Lo reviso"] },
    sk: { question: ["Áno", "Nie", "Pozriem sa"], thanks: ["Nemáš za čo", "V poriadku"], other: ["Ďakujem", "OK", "Pozriem sa"] },
    id: { question: ["Ya", "Tidak", "Saya cek dulu"], thanks: ["Sama-sama", "Tidak masalah"], other: ["Terima kasih", "Oke", "Saya cek dulu"] },
}

const thanksWords = /\b(thanks|thank you|thx|gracias|ďakujem|dakujem|vďaka|terima kasih|makasih)\b/i
const languageHints: [ReplyLanguage, RegExp][] = [
    ["es", /\b(hola|gracias|por favor|pedido|cuando|dónde|qué)\b/i],
    ["sk", /\b(ahoj|ďakujem|prosím|kedy|kde|objednávka|áno|nie)\b/i],
    ["id", /\b(halo|terima kasih|tolong|kapan|dimana|pesanan|sudah|belum|ya)\b/i],
]

export function quickRepliesFor(lastMessage: string): string[] {
    const text = lastMessage.trim()
    if (!text) {
        return []
    }
    const language = languageHints.find(([, pattern]) => pattern.test(text))?.[0] ?? "en"
    const set = replies[language]
    if (thanksWords.test(text)) {
        return set.thanks
    }
    return text.endsWith("?") ? set.question : set.other
}
