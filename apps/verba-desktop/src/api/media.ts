import { t } from "../i18n"
import { fetch as nativeFetch } from "@tauri-apps/plugin-http"
import { appKey, mobileApiUrl } from "../config"
import { currentBearerToken } from "./http"

export class MediaUnavailable extends Error {
    constructor(public readonly status: number) {
        super(t("The file could not be loaded (:status)", { status }))
    }
}

const WEB_VERBA_PREFIX = "/vx/"
const loaded = new Map<string, Promise<string>>()

export function needsSignedFetch(url: string | null | undefined): boolean {
    return !!url && url.includes(WEB_VERBA_PREFIX)
}

function mobileUrlOf(url: string): string {
    return `${mobileApiUrl}/verba/${url.slice(url.indexOf(WEB_VERBA_PREFIX) + WEB_VERBA_PREFIX.length)}`
}

async function fetchAsObjectUrl(url: string): Promise<string> {
    const headers: Record<string, string> = { "X-Aiku-App-Key": appKey }
    const token = currentBearerToken()
    if (token) {
        headers.Authorization = `Bearer ${token}`
    }
    const response = await nativeFetch(mobileUrlOf(url), { headers })
    if (!response.ok) {
        throw new MediaUnavailable(response.status)
    }
    return URL.createObjectURL(await response.blob())
}

export function viewableUrl(url: string): Promise<string> {
    if (!needsSignedFetch(url)) {
        return Promise.resolve(url)
    }
    let pending = loaded.get(url)
    if (!pending) {
        pending = fetchAsObjectUrl(url)
        pending.catch(() => loaded.delete(url))
        loaded.set(url, pending)
    }
    return pending
}

export async function fileBytes(url: string): Promise<ArrayBuffer> {
    const source = await viewableUrl(url)
    const response = source.startsWith("blob:") ? await fetch(source) : await nativeFetch(source)
    if (!response.ok) {
        throw new MediaUnavailable(response.status)
    }
    return response.arrayBuffer()
}

export async function downloadFile(url: string, fileName: string) {
    const link = document.createElement("a")
    link.href = await viewableUrl(url)
    link.download = fileName
    link.click()
}

export function forgetLoadedMedia() {
    loaded.forEach((pending) => pending.then((objectUrl) => URL.revokeObjectURL(objectUrl)).catch(() => undefined))
    loaded.clear()
}
