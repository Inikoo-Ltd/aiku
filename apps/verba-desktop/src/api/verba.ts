import { ApiError, apiRequest } from "./http"
import type { Conversation, ConversationList, Message, Profile, RealtimeServer, SignedInUser, VerbaSettings } from "./types"

export type SignInResult =
    | { kind: "signed-in", token: string, user: SignedInUser }
    | { kind: "code-needed" }
    | { kind: "two-factor-setup-needed" }
    | { kind: "app-key-rejected" }
    | { kind: "rejected", message: string }

interface LoginResponse {
    token: string
    user: { id: number, username: string, contact_name?: string | null }
}

export async function signIn(username: string, password: string, deviceName: string, oneTimePassword?: string): Promise<SignInResult> {
    try {
        const response = await apiRequest<LoginResponse>("POST", "login", {
            username,
            password,
            device_name: deviceName,
            one_time_password: oneTimePassword || undefined,
        })
        return {
            kind: "signed-in",
            token: response.token,
            user: { id: response.user.id, username: response.user.username, name: response.user.contact_name || response.user.username },
        }
    } catch (error) {
        if (!(error instanceof ApiError)) {
            throw error
        }
        if (error.status === 404) {
            return { kind: "app-key-rejected" }
        }
        if (error.body.code === "otp_required") {
            return { kind: "code-needed" }
        }
        if (error.body.code === "two_factor_setup_required") {
            return { kind: "two-factor-setup-needed" }
        }
        const fieldErrors = error.body.errors as Record<string, string[]> | undefined
        const firstFieldError = fieldErrors ? Object.values(fieldErrors).flat()[0] : undefined
        return { kind: "rejected", message: firstFieldError || error.message }
    }
}

export const signOut = () => apiRequest<unknown>("POST", "logout", {})

export const loadProfile = () => apiRequest<{ data: Profile }>("GET", "profile").then((response) => response.data)

export const loadRealtimeServer = () => apiRequest<{ data: RealtimeServer | null }>("GET", "realtime").then((response) => response.data)

export const authorizeChannel = (socketId: string, channelName: string) =>
    apiRequest<{ auth: string }>("POST", "broadcasting/auth", { socket_id: socketId, channel_name: channelName }).then((response) => response.auth)

export const loadVerbaSettings = () => apiRequest<{ data: VerbaSettings }>("GET", "verba/settings").then((response) => response.data)

export const loadConversations = () => apiRequest<ConversationList>("GET", "verba/conversations")

export const loadMessages = (conversation: Conversation, beforeId?: number) =>
    apiRequest<{ data: Message[] }>("GET", `verba/conversations/${conversation.ulid}/messages${beforeId ? `?before_id=${beforeId}` : ""}`).then((response) => response.data)

export function sendMessage(conversation: Conversation, text: string) {
    const fields = new FormData()
    fields.append("body", text)
    return apiRequest<{ data: Message }>("POST", `verba/conversations/${conversation.ulid}/messages`, fields).then((response) => response.data)
}

export const markConversationRead = (conversation: Conversation) => apiRequest<unknown>("POST", `verba/conversations/${conversation.ulid}/read`, {})

export const markMessagesDelivered = () => apiRequest<unknown>("POST", "verba/delivered", {})
