import { invoke } from "@tauri-apps/api/core"
import { browserSessionIntegration, captureException, dedupeIntegration, eventFiltersIntegration, globalHandlersIntegration, httpContextIntegration, init, setUser, type ErrorEvent } from "@sentry/browser"
import { watch } from "vue"
import { AikuUnreachable, ApiError, UserFacingError } from "../api/http"
import { session } from "../session/session"
import { windowRole } from "./callWindows"

const MOST_REPORTS_AN_HOUR = 20
const HOUR_MS = 3_600_000
const LONGEST_MESSAGE = 500
const LONGEST_READ = 2000

const reportTimes: number[] = []

function isWithinLimit() {
    const now = Date.now()
    while (reportTimes.length && now - reportTimes[0] > HOUR_MS) {
        reportTimes.shift()
    }
    if (reportTimes.length >= MOST_REPORTS_AN_HOUR) {
        return false
    }
    reportTimes.push(now)
    return true
}

const withoutQuery = (url: string) => url.split(/[?#]/)[0]

const withoutPrivateText = (text: string) =>
    text
        .slice(0, LONGEST_READ)
        .replace(/["“”`][\s\S]*$/, "…")
        .replace(/([a-z][a-z\d+.-]*:\/\/[^\s/?#]*)\S*/gi, "$1")
        .replace(/\S+@\S+/g, "…")
        .slice(0, LONGEST_MESSAGE)

const isSourceFile = (filename: string | undefined) => !!filename && /^[a-z][a-z\d+.-]*:\/\/\S+$/i.test(filename)

const isExpected = (error: unknown) => error instanceof ApiError || error instanceof UserFacingError || error instanceof AikuUnreachable

function withoutPrivateData(event: ErrorEvent): ErrorEvent {
    delete event.extra
    delete event.breadcrumbs
    delete event.server_name
    event.user = { id: event.user?.id, geo: {} }
    if (event.message) {
        event.message = withoutPrivateText(event.message)
    }
    if (event.request) {
        event.request = {
            url: withoutQuery(event.request.url ?? ""),
            headers: { "User-Agent": navigator.userAgent },
        }
    }
    for (const exception of event.exception?.values ?? []) {
        exception.value = withoutPrivateText(exception.value ?? "")
        if (exception.stacktrace?.frames) {
            exception.stacktrace.frames = exception.stacktrace.frames
                .filter((frame) => isSourceFile(frame.filename))
                .map((frame) => ({ ...frame, filename: withoutQuery(frame.filename ?? ""), abs_path: undefined }))
        }
    }
    return event
}

export function startCrashReporting() {
    const dsn = import.meta.env.VITE_SENTRY_DSN
    if (!dsn) {
        return
    }
    init({
        dsn,
        release: __VERBA_RELEASE__,
        environment: import.meta.env.DEV ? "local" : "production",
        initialScope: { tags: { window: windowRole, side: "window" } },
        maxBreadcrumbs: 0,
        attachStacktrace: false,
        enhanceFetchErrorMessages: false,
        dataCollection: { userInfo: false, cookies: false, httpHeaders: false, httpBodies: [], urlQueryParams: false },
        defaultIntegrations: false,
        integrations: [
            eventFiltersIntegration(),
            globalHandlersIntegration(),
            dedupeIntegration(),
            httpContextIntegration(),
            ...(windowRole === "main" ? [browserSessionIntegration({ lifecycle: "page" })] : []),
        ],
        beforeSend: (event, hint) => (isExpected(hint.originalException) || (event.level !== "warning" && !isWithinLimit()) ? null : withoutPrivateData(event)),
    })
    watch(
        () => session.user?.id ?? null,
        (userId) => {
            setUser(userId ? { id: String(userId) } : null)
            if (windowRole === "main") {
                void invoke("set_crash_report_user", { userId }).catch(() => undefined)
            }
        },
        { immediate: true },
    )
}

export const reportCrash = (error: unknown) => void captureException(error)
