import { getVersion } from "@tauri-apps/api/app"
import { invoke } from "@tauri-apps/api/core"
import { fetch as nativeFetch } from "@tauri-apps/plugin-http"
import { appKey, mobileApiUrl } from "../config"
import { reportTrouble, routeOf } from "../desktop/troubleReports"

const REQUEST_TIMEOUT_MS = 30_000
const UPLOAD_TIMEOUT_MS = 180_000
const SLOWED_AFTER_MS = 5_000

export class ApiError extends Error {
    constructor(public readonly status: number, public readonly body: Record<string, unknown>) {
        super(typeof body.message === "string" && body.message ? body.message : `aiku answered ${status}`)
    }
}

export class UserFacingError extends Error {}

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

const userAgent = navigator.userAgent
const appPlatform = /Windows/i.test(userAgent) ? "windows" : /Mac/i.test(userAgent) ? "macos" : "linux"
const appSystem = (/Windows NT [\d.]+|Mac OS X [\d_]+|Linux [\w.-]+/i.exec(userAgent)?.[0] ?? appPlatform).replaceAll("_", ".")
let appVersion = ""
void getVersion().then((version) => (appVersion = version), () => undefined)

const BACKGROUND_AFTER_MS = 30_000
let lastUserInputAt = Date.now()
;["pointermove", "pointerdown", "keydown", "wheel", "touchstart"].forEach((type) =>
    window.addEventListener(type, () => (lastUserInputAt = Date.now()), { capture: true, passive: true }),
)

export async function apiRequest<T>(method: string, path: string, body?: unknown, extraHeaders: Record<string, string> = {}): Promise<T> {
    const headers: Record<string, string> = {
        ...extraHeaders,
        "Accept": "application/json",
        "Accept-Language": connection.acceptLanguage,
        "X-Aiku-App-Key": appKey,
        "X-Aiku-App": "verba",
        "X-Aiku-Platform": appPlatform,
        "X-Aiku-Os": appSystem,
    }
    if (appVersion) {
        headers["X-Aiku-App-Version"] = appVersion
    }
    if (Date.now() - lastUserInputAt > BACKGROUND_AFTER_MS) {
        headers["X-Background-Request"] = "1"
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

    const url = `${mobileApiUrl}/${path.replace(/^\/+/, "")}`
    const timeoutMs = body instanceof FormData ? UPLOAD_TIMEOUT_MS : REQUEST_TIMEOUT_MS
    const controller = new AbortController()
    const startedAt = Date.now()
    let timer: ReturnType<typeof setTimeout> | undefined
    const tooSlow = new Promise<never>((_, reject) => {
        timer = setTimeout(() => {
            controller.abort()
            reportSlowRequest(method, path, timeoutMs, Date.now() - startedAt)
            reject(new ApiError(408, {}))
        }, timeoutMs)
    })

    let response: Response
    let text: string
    try {
        response = await Promise.race([nativeFetch(url, { method, headers, body: requestBody, signal: controller.signal }), tooSlow])
        text = await Promise.race([response.text(), tooSlow])
    } catch (error) {
        if (error instanceof ApiError) {
            throw error
        }
        void reportTrouble(`aiku could not be reached: ${method} ${routeOf(path)}`)
        throw new AikuUnreachable()
    } finally {
        clearTimeout(timer)
    }

    const parsed = text ? safeJson(text) : {}

    if (response.status === 401 && connection.bearerToken) {
        connection.onSessionEnded()
    }
    if (!response.ok) {
        throw new ApiError(response.status, parsed)
    }
    return parsed as T
}

function reportSlowRequest(method: string, path: string, timeoutMs: number, waitedMs: number) {
    void invoke("report_problem", { message: `${method} ${path} gave no answer within ${timeoutMs / 1000}s` }).catch(() => undefined)
    if (waitedMs < timeoutMs + SLOWED_AFTER_MS) {
        void reportTrouble(`No answer in ${timeoutMs / 1000} seconds: ${method} ${routeOf(path)}`)
    }
}

function safeJson(text: string): Record<string, unknown> {
    try {
        return JSON.parse(text)
    } catch {
        return {}
    }
}
