import Pusher from "pusher-js"
import { ref } from "vue"
import { authorizeChannel, loadRealtimeServer } from "../api/verba"

export type LiveState = "connecting" | "connected" | "offline"

export const liveState = ref<LiveState>("connecting")

export type LiveEventHandler = (event: string, payload: Record<string, unknown>) => void

const SECURE_SCHEME = "https"

export async function connectLive(userId: number, onEvent: LiveEventHandler): Promise<() => void> {
    const server = await loadRealtimeServer()
    if (!server) {
        liveState.value = "offline"
        return () => undefined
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

    pusher.connection.bind("state_change", ({ current }: { current: string }) => {
        liveState.value = current === "connected" ? "connected" : current === "connecting" || current === "initialized" ? "connecting" : "offline"
    })

    pusher.subscribe(`private-grp.personal.${userId}`).bind_global((event: string, payload: unknown) => {
        if (event.startsWith("pusher:") || event.startsWith("pusher_internal:")) {
            return
        }
        const data = typeof payload === "string" ? JSON.parse(payload) : payload
        if (data && typeof data === "object") {
            onEvent(event, data as Record<string, unknown>)
        }
    })

    return () => pusher.disconnect()
}
