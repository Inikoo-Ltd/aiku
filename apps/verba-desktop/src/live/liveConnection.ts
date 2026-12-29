import { invoke } from "@tauri-apps/api/core"
import Pusher from "pusher-js"
import { ref } from "vue"
import { ApiError } from "../api/http"
import { authorizeChannel, loadRealtimeServer } from "../api/verba"
import { hasJustWoken } from "../desktop/computerSleep"
import { reportTrouble } from "../desktop/troubleReports"

export type LiveState = "connecting" | "connected" | "offline"

export const liveState = ref<LiveState>("connecting")

export type LiveEventHandler = (event: string, payload: Record<string, unknown>, channel: string) => void

export interface LiveConnection {
    listen: (channel: string) => void
    disconnect: () => void
}

const SECURE_SCHEME = "https"
const OUTAGE_CHECK_MS = 15_000
const OUTAGE_REPORTED_AFTER_MS = 120_000

function watchForOutage() {
    let offlineMs = 0
    let checkedAt = Date.now()
    let lastCode = "none"
    const timer = setInterval(async () => {
        const passed = Math.min(Date.now() - checkedAt, OUTAGE_CHECK_MS * 2)
        checkedAt = Date.now()
        if ((await hasJustWoken()) || liveState.value === "connected") {
            offlineMs = 0
            return
        }
        const before = offlineMs
        offlineMs += passed
        if (before < OUTAGE_REPORTED_AFTER_MS && offlineMs >= OUTAGE_REPORTED_AFTER_MS) {
            void reportTrouble("Live connection down for 2 minutes", { code: lastCode })
        }
    }, OUTAGE_CHECK_MS)
    return {
        failedWith: (code: unknown) => (lastCode = typeof code === "number" ? String(code) : "none"),
        stop: () => clearInterval(timer),
    }
}

export async function connectLive(onEvent: LiveEventHandler): Promise<LiveConnection> {
    const server = await loadRealtimeServer().catch((error: Error) => {
        void invoke("report_problem", { message: `Live connection settings could not be loaded: ${error.message}` }).catch(() => undefined)
        void reportTrouble("Live connection settings could not be loaded", { status: error instanceof ApiError ? error.status : "none" })
        return null
    })
    if (!server) {
        void invoke("report_problem", { message: "aiku gave no live connection server, so Verba stays offline" }).catch(() => undefined)
        liveState.value = "offline"
        return { listen: () => undefined, disconnect: () => undefined }
    }

    const pusher = new Pusher(server.key, {
        cluster: server.cluster || "mt1",
        wsHost: server.host,
        wsPort: server.port,
        wssPort: server.port,
        forceTLS: (server.scheme ?? SECURE_SCHEME) === SECURE_SCHEME,
        enabledTransports: ["ws", "wss"],
        disableStats: true,
        channelAuthorization: {
            transport: "ajax",
            endpoint: "",
            customHandler: ({ socketId, channelName }, callback) => {
                authorizeChannel(socketId, channelName)
                    .then((auth) => callback(null, { auth }))
                    .catch((error: Error) => callback(error, null))
            },
        },
    })

    const outage = watchForOutage()

    pusher.connection.bind("error", (error: { data?: { code?: number }, error?: { data?: { code?: number } } } | null) => {
        outage.failedWith(error?.data?.code ?? error?.error?.data?.code)
        void invoke("report_problem", { message: `Live connection to ${server.host ?? "pusher"}:${server.port ?? ""} failed: ${JSON.stringify(error).slice(0, 600)}` }).catch(() => undefined)
    })

    pusher.connection.bind("state_change", ({ current }: { current: string }) => {
        liveState.value = current === "connected" ? "connected" : current === "connecting" || current === "initialized" ? "connecting" : "offline"
    })

    const listening = new Set<string>()

    return {
        listen(channelName: string) {
            const name = channelName.startsWith("private-") ? channelName : `private-${channelName}`
            if (listening.has(name)) {
                return
            }
            listening.add(name)
            pusher.subscribe(name).bind_global((event: string, payload: unknown) => {
                if (event.startsWith("pusher:") || event.startsWith("pusher_internal:")) {
                    return
                }
                const data = typeof payload === "string" ? JSON.parse(payload) : payload
                if (data && typeof data === "object") {
                    onEvent(event, data as Record<string, unknown>, name)
                }
            })
        },
        disconnect: () => {
            outage.stop()
            pusher.disconnect()
        },
    }
}
