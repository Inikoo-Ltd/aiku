const WEB_ADDRESS = /^https?:\/\/[^\s<>"]+\.[^\s<>"]+$/

export function webAddressOf(typed: string): string | null {
    const address = typed.trim().replace(/\(/g, "%28").replace(/\)/g, "%29")
    const withScheme = /^https?:\/\//i.test(address) ? address.replace(/^https?:\/\//i, (scheme) => scheme.toLowerCase()) : `https://${address}`
    return WEB_ADDRESS.test(withScheme) ? withScheme : null
}

export function linkMarkupOf(text: string, address: string): string {
    const label = text.replace(/[[\]\s]+/g, " ").trim()
    return label && label !== address ? `[${label}](${address})` : address
}

export const looksLikeWebAddress = (text: string) => /^(https?:\/\/|www\.)\S+$/i.test(text.trim())
