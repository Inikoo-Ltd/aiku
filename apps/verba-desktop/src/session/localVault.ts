import { forgetSecret, readSecret, storeSecret } from "./keychain"

const STORAGE_PREFIX = "verba.vault."
const KEY_BYTES = 32
const NONCE_BYTES = 12

let vaultKey: Promise<CryptoKey> | null = null
let timesEmptied = 0

const CHUNK_BYTES = 0x8000

function toBase64(bytes: Uint8Array) {
    let binary = ""
    for (let start = 0; start < bytes.length; start += CHUNK_BYTES) {
        binary += String.fromCharCode(...bytes.subarray(start, start + CHUNK_BYTES))
    }
    return btoa(binary)
}
const fromBase64 = (text: string) => Uint8Array.from(atob(text), (character) => character.charCodeAt(0))

async function loadOrCreateVaultKey(): Promise<CryptoKey> {
    let encodedKey = await readSecret("local-data-key")
    if (!encodedKey) {
        encodedKey = toBase64(crypto.getRandomValues(new Uint8Array(KEY_BYTES)))
        await storeSecret("local-data-key", encodedKey)
    }
    return crypto.subtle.importKey("raw", fromBase64(encodedKey), "AES-GCM", false, ["encrypt", "decrypt"])
}

function currentVaultKey(): Promise<CryptoKey> {
    vaultKey ??= loadOrCreateVaultKey()
    return vaultKey
}

export async function keepEncrypted(name: string, value: unknown) {
    const emptiedBefore = timesEmptied
    try {
        const nonce = crypto.getRandomValues(new Uint8Array(NONCE_BYTES))
        const plaintext = new TextEncoder().encode(JSON.stringify(value))
        const ciphertext = new Uint8Array(await crypto.subtle.encrypt({ name: "AES-GCM", iv: nonce }, await currentVaultKey(), plaintext))
        const sealed = new Uint8Array(nonce.length + ciphertext.length)
        sealed.set(nonce)
        sealed.set(ciphertext, nonce.length)
        if (emptiedBefore === timesEmptied) {
            localStorage.setItem(STORAGE_PREFIX + name, toBase64(sealed))
        }
    } catch {
        localStorage.removeItem(STORAGE_PREFIX + name)
    }
}

export async function readEncrypted<T>(name: string): Promise<T | null> {
    const stored = localStorage.getItem(STORAGE_PREFIX + name)
    if (!stored) {
        return null
    }
    try {
        const sealed = fromBase64(stored)
        const plaintext = await crypto.subtle.decrypt(
            { name: "AES-GCM", iv: sealed.slice(0, NONCE_BYTES) },
            await currentVaultKey(),
            sealed.slice(NONCE_BYTES),
        )
        return JSON.parse(new TextDecoder().decode(plaintext)) as T
    } catch {
        localStorage.removeItem(STORAGE_PREFIX + name)
        return null
    }
}

export async function emptyVault() {
    timesEmptied++
    Object.keys(localStorage)
        .filter((key) => key.startsWith(STORAGE_PREFIX))
        .forEach((key) => localStorage.removeItem(key))
    vaultKey = null
    await forgetSecret("local-data-key")
}

export async function sealText(text: string): Promise<string> {
    const nonce = crypto.getRandomValues(new Uint8Array(NONCE_BYTES))
    const plaintext = new TextEncoder().encode(text)
    const ciphertext = new Uint8Array(await crypto.subtle.encrypt({ name: "AES-GCM", iv: nonce }, await currentVaultKey(), plaintext))
    const sealed = new Uint8Array(nonce.length + ciphertext.length)
    sealed.set(nonce)
    sealed.set(ciphertext, nonce.length)
    return toBase64(sealed)
}

export async function unseal<T>(text: string): Promise<T | null> {
    try {
        const sealed = fromBase64(text)
        const plaintext = await crypto.subtle.decrypt({ name: "AES-GCM", iv: sealed.slice(0, NONCE_BYTES) }, await currentVaultKey(), sealed.slice(NONCE_BYTES))
        return JSON.parse(new TextDecoder().decode(plaintext)) as T
    } catch {
        return null
    }
}
