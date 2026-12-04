import { fetch as nativeFetch } from "@tauri-apps/plugin-http"
import { appKey, mobileApiUrl } from "../config"

export class ApiError extends Error {
    constructor(public readonly status: number, public readonly body: Record<string, unknown>) {
        super(typeof body.message === "string" && body.message ? body.message : `aiku answered ${status}`)
    }
}

export class AikuUnreachable extends Error {
    constructor() {
        super("aiku could not be reached")
    }
}

const connection = {
    bearerToken: null as string | null,
    acceptLanguage: navigator.language || "en",
    onSessionEnded: (() => undefined) as () => void,
}

export function useBearerToken(token: string | null) {
    connection.bearerToken = token
}

export function currentBearerToken() {
    return connection.bearerToken
}

export function useAcceptLanguage(code: string) {
    connection.acceptLanguage = code
}

export function whenSessionEnds(handler: () => void) {
    connection.onSessionEnded = handler
}

export async function apiRequest<T>(method: string, path: string, body?: unknown): Promise<T> {
    const headers: Record<string, string> = {
        "Accept": "application/json",
        "Accept-Language": connection.acceptLanguage,
        "X-Aiku-App-Key": appKey,
    }
    if (connection.bearerToken) {
        headers.Authorization = `Bearer ${connection.bearerToken}`
    }

    let requestBody: BodyInit | undefined
    if (body instanceof FormData) {
        requestBody = body
    } else if (body !== undefined) {
        headers["Content-Type"] = "application/json"
        requestBody = JSON.stringify(body)
    }

    let response: Response
    try {
        response = await nativeFetch(`${mobileApiUrl}/${path.replace(/^\/+/, "")}`, { method, headers, body: requestBody })
    } catch {
        throw new AikuUnreachable()
    }

    const text = await response.text()
    const parsed = text ? safeJson(text) : {}

    if (response.status === 401 && connection.bearerToken) {
        connection.onSessionEnded()
    }
    if (!response.ok) {
        throw new ApiError(response.status, parsed)
    }
    return parsed as T
}

function safeJson(text: string): Record<string, unknown> {
    try {
        return JSON.parse(text)
    } catch {
        return {}
    }
}
