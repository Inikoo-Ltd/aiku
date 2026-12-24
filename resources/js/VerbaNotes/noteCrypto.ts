/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 25 Dec 2026 00:20:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/*
 * The encryption of My notes (INI-788), format 1. The same bytes come out of the web, Verba Desktop, Android and iPhone:
 * tests/fixtures/verba-notes-format-1.json holds the examples every app is tested against. Nothing here talks to aiku.
 */

export const FORMAT = 1
export const FEWEST_ITERATIONS = 600_000
export const MOST_ITERATIONS = 10_000_000
export const PASSPHRASE_WORDS = 7

export interface LockedKey {
    key_id: string
    revision: number
    format: number
    iterations: number
    salt: string
    passphrase_nonce: string
    passphrase_wrapped_key: string
    recovery_nonce: string
    recovery_wrapped_key: string
}

export interface SealedNote {
    id: string
    key_id: string
    version: number
    nonce: string
    ciphertext: string
    updated_at: string | null
}

export type PassphraseLock = Pick<LockedKey, "iterations" | "salt" | "passphrase_nonce" | "passphrase_wrapped_key">
export type NewLockedKey = Omit<LockedKey, "revision"> & { write_proof: string }

/** What an unlocked device holds. The proof goes with every save and delete: a stolen sign-in without the key cannot make it. */
export interface OpenKey {
    key: CryptoKey
    proof: string
}

export class WrongSecret extends Error {}

export class RefusedKey extends Error {}

const utf8 = new TextEncoder()

export const toBase64 = (bytes: Uint8Array) => {
    let binary = ""
    for (let start = 0; start < bytes.length; start += 0x8000) {
        binary += String.fromCharCode(...bytes.subarray(start, start + 0x8000))
    }
    return btoa(binary)
}

export const fromBase64 = (text: string) => Uint8Array.from(atob(text), (character) => character.charCodeAt(0))

const randomBytes = (length: number) => crypto.getRandomValues(new Uint8Array(length))

const importAes = (raw: Uint8Array, usages: KeyUsage[] = ["encrypt", "decrypt"]) => crypto.subtle.importKey("raw", raw as BufferSource, "AES-GCM", false, usages)

const keyLabel = (lock: "passphrase" | "recovery", keyId: string, userId: number) => utf8.encode(`verba-notes|${FORMAT}|key|${lock}|${keyId.toLowerCase()}|${userId}`)

const noteLabel = (keyId: string, noteId: string, userId: number, version: number) =>
    utf8.encode(`verba-notes|${FORMAT}|note|${keyId.toLowerCase()}|${noteId.toLowerCase()}|${userId}|${version}`)

async function seal(key: CryptoKey, plain: Uint8Array, label: Uint8Array) {
    const nonce = randomBytes(12)
    const sealed = await crypto.subtle.encrypt({ name: "AES-GCM", iv: nonce, additionalData: label as BufferSource }, key, plain as BufferSource)
    return { nonce: toBase64(nonce), sealed: toBase64(new Uint8Array(sealed)) }
}

async function unseal(key: CryptoKey, nonce: string, sealed: string, label: Uint8Array) {
    return new Uint8Array(await crypto.subtle.decrypt({ name: "AES-GCM", iv: fromBase64(nonce), additionalData: label as BufferSource }, key, fromBase64(sealed)))
}

const WHITE_SPACE = /[\u0009-\u000D\u0020\u0085\u00A0\u1680\u2000-\u200A\u2028\u2029\u202F\u205F\u3000]+/g

/** Every app cleans it exactly like this, or a right passphrase is refused on another device. */
export const cleanPassphrase = (passphrase: string) => passphrase.normalize("NFKC").replace(WHITE_SPACE, " ").replace(/^ | $/g, "")

export async function keyFromPassphrase(passphrase: string, salt: Uint8Array, iterations: number) {
    if (!Number.isInteger(iterations) || iterations < FEWEST_ITERATIONS || iterations > MOST_ITERATIONS) {
        throw new RefusedKey("The lock on this key is too weak.")
    }
    const material = await crypto.subtle.importKey("raw", utf8.encode(cleanPassphrase(passphrase)), "PBKDF2", false, ["deriveKey"])
    return crypto.subtle.deriveKey({ name: "PBKDF2", hash: "SHA-256", salt: salt as BufferSource, iterations }, material, { name: "AES-GCM", length: 256 }, false, ["encrypt", "decrypt"])
}

const RECOVERY_LETTERS = "0123456789ABCDEFGHJKMNPQRSTVWXYZ"

/** 32 random bytes and a check byte, in Crockford letters: 53 characters in groups of four. */
export async function writeRecoveryKey(secret: Uint8Array) {
    const check = new Uint8Array(await crypto.subtle.digest("SHA-256", secret as BufferSource))[0]
    let bits = [...secret, check].map((byte) => byte.toString(2).padStart(8, "0")).join("")
    bits = bits.padEnd(Math.ceil(bits.length / 5) * 5, "0")
    const letters = bits.match(/.{5}/g)!.map((group) => RECOVERY_LETTERS[parseInt(group, 2)]).join("")
    return letters.match(/.{1,4}/g)!.join("-")
}

export async function readRecoveryKey(text: string) {
    const letters = text.toUpperCase().replace(/O/g, "0").replace(/[IL]/g, "1").replace(/[^0-9A-Z]/g, "")
    const bits = [...letters].map((letter) => RECOVERY_LETTERS.indexOf(letter)).map((value) => (value < 0 ? "x" : value.toString(2).padStart(5, "0"))).join("")
    if (letters.length !== 53 || bits.includes("x")) {
        throw new WrongSecret()
    }
    const bytes = Uint8Array.from(bits.slice(0, 264).match(/.{8}/g)!.map((byte) => parseInt(byte, 2)))
    const secret = bytes.slice(0, 32)
    if (new Uint8Array(await crypto.subtle.digest("SHA-256", secret as BufferSource))[0] !== bytes[32]) {
        throw new WrongSecret()
    }
    return secret
}

async function lockWithPassphrase(dataKey: Uint8Array, passphrase: string, keyId: string, userId: number): Promise<PassphraseLock> {
    const salt = randomBytes(16)
    const locked = await seal(await keyFromPassphrase(passphrase, salt, FEWEST_ITERATIONS), dataKey, keyLabel("passphrase", keyId, userId))
    return { iterations: FEWEST_ITERATIONS, salt: toBase64(salt), passphrase_nonce: locked.nonce, passphrase_wrapped_key: locked.sealed }
}

async function unlocked(dataKey: Uint8Array, keyId: string, userId: number): Promise<OpenKey> {
    const signer = await crypto.subtle.importKey("raw", dataKey as BufferSource, { name: "HMAC", hash: "SHA-256" }, false, ["sign"])
    const proof = await crypto.subtle.sign("HMAC", signer, utf8.encode(`verba-notes|${FORMAT}|write|${keyId.toLowerCase()}|${userId}`))
    return { key: await importAes(dataKey), proof: toBase64(new Uint8Array(proof)) }
}

/** A new data key locked both ways. The recovery key is shown to the person once and is nowhere else. */
export async function makeKey(passphrase: string, userId: number): Promise<{ locked: NewLockedKey; open: OpenKey; recoveryKey: string }> {
    const keyId = crypto.randomUUID()
    const dataKey = randomBytes(32)
    const recoverySecret = randomBytes(32)
    const recovery = await seal(await importAes(recoverySecret), dataKey, keyLabel("recovery", keyId, userId))
    const open = await unlocked(dataKey, keyId, userId)
    const locked: NewLockedKey = {
        key_id: keyId,
        format: FORMAT,
        ...(await lockWithPassphrase(dataKey, passphrase, keyId, userId)),
        recovery_nonce: recovery.nonce,
        recovery_wrapped_key: recovery.sealed,
        write_proof: open.proof,
    }
    const recoveryKey = await writeRecoveryKey(recoverySecret)
    dataKey.fill(0)
    recoverySecret.fill(0)
    return { locked, open, recoveryKey }
}

export type Secret = { passphrase: string } | { recoveryKey: string }

async function rawDataKey(locked: LockedKey, secret: Secret, userId: number) {
    if (locked.format !== FORMAT) {
        throw new RefusedKey("Update this app to open your notes.")
    }
    const usesPassphrase = "passphrase" in secret
    const lock = usesPassphrase
        ? await keyFromPassphrase(secret.passphrase, fromBase64(locked.salt), locked.iterations)
        : await importAes(await readRecoveryKey(secret.recoveryKey))
    try {
        return usesPassphrase
            ? await unseal(lock, locked.passphrase_nonce, locked.passphrase_wrapped_key, keyLabel("passphrase", locked.key_id, userId))
            : await unseal(lock, locked.recovery_nonce, locked.recovery_wrapped_key, keyLabel("recovery", locked.key_id, userId))
    } catch {
        throw new WrongSecret()
    }
}

export async function openKey(locked: LockedKey, secret: Secret, userId: number): Promise<OpenKey> {
    const dataKey = await rawDataKey(locked, secret, userId)
    const open = await unlocked(dataKey, locked.key_id, userId)
    dataKey.fill(0)
    return open
}

export async function changePassphrase(locked: LockedKey, secret: Secret, passphrase: string, userId: number): Promise<PassphraseLock> {
    const dataKey = await rawDataKey(locked, secret, userId)
    const lock = await lockWithPassphrase(dataKey, passphrase, locked.key_id, userId)
    dataKey.fill(0)
    return lock
}

/** Fields this app does not know stay in the note, so an older app never loses what a newer one added. */
export interface Note {
    [other: string]: unknown
    title: string
    text: string
    secret: boolean
}

export async function sealNote(key: CryptoKey, note: Note, keyId: string, noteId: string, userId: number, version: number) {
    const plain = utf8.encode(JSON.stringify(note))
    const { nonce, sealed } = await seal(key, plain, noteLabel(keyId, noteId, userId, version))
    return { nonce, ciphertext: sealed }
}

export async function openNote(key: CryptoKey, sealed: SealedNote, userId: number): Promise<Note> {
    const plain = await unseal(key, sealed.nonce, sealed.ciphertext, noteLabel(sealed.key_id, sealed.id, userId, sealed.version))
    const note = JSON.parse(new TextDecoder().decode(plain))
    return { ...note, title: String(note.title ?? ""), text: String(note.text ?? ""), secret: !!note.secret }
}

const ULID_LETTERS = "0123456789abcdefghjkmnpqrstvwxyz"

export function newNoteId() {
    let time = Date.now()
    let head = ""
    for (let place = 0; place < 10; place++) {
        head = ULID_LETTERS[time % 32] + head
        time = Math.floor(time / 32)
    }
    return head + [...randomBytes(16)].map((byte) => ULID_LETTERS[byte % 32]).join("")
}
