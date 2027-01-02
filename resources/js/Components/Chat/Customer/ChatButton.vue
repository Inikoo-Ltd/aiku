<script setup lang="ts">
import { ref, inject, onMounted, onBeforeUnmount, watch, computed, defineAsyncComponent } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faXmark, faEllipsisVertical, faTimesCircle, faChevronLeft } from "@fortawesome/free-solid-svg-icons"
import {
    faWhatsapp,
    faFacebookF,
    faFacebookMessenger,
    faInstagram,
    faXTwitter,
    faTelegram,
    faTiktok,
    faYoutube,
    faLinkedinIn,
    faLine,
    faWeixin,
    faPinterest,
    faSnapchat,
    faDiscord,
} from "@fortawesome/free-brands-svg-icons"
import { library } from "@fortawesome/fontawesome-svg-core"
import { Dialog, DialogPanel, DialogTitle, TransitionChild, TransitionRoot } from "@headlessui/vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { playNotificationSoundFile, buildStorageUrl } from "@/Composables/useNotificationSound"
import { useShoppingAssistant } from "@/Iris/Composables/useShoppingAssistant"
import { ctrans } from "@/Composables/useTrans"
import { notify } from "@kyvg/vue3-notification"
import axios from "axios"
import { router, usePage } from "@inertiajs/vue3"
import { faSpinner, faComments, faEnvelope, faPhone, faGlobe, faMapMarkerAlt, faLightbulb, faQuestionCircle, faTruck, faVideo, faStoreAlt } from "@fal"
import { useWindowSize } from "@vueuse/core"
import { useBundle } from "../../../Composables/useBundle"
import { useFloatingButtonsDrag } from "@/Iris/Composables/useFloatingButtonsDrag"
import Image from "@common/Components/Image.vue"
import AssistantIcon from "@/Iris/Components/AssistantIcon.vue"

const MessageArea = defineAsyncComponent(() => import("@/Components/Chat/Customer/MessageArea.vue"))
const MessageHistory = defineAsyncComponent(() => import("@/Components/Chat/MessageHistory.vue"))
const HistoryChatList = defineAsyncComponent(() => import("@/Components/Chat/HistoryChatList.vue"))
const OfflineChatForm = defineAsyncComponent(() => import("../OfflineChatForm.vue"))
const MerlinChat = defineAsyncComponent(() => import("@/Components/Chat/Customer/MerlinChat.vue"))
const AppointmentDialog = defineAsyncComponent(() => import("@/Iris/Components/AppointmentDialog.vue"))

library.add(
    faWhatsapp, faFacebookF, faFacebookMessenger, faInstagram, faXTwitter, faTelegram, faTiktok,
    faYoutube, faLinkedinIn, faLine, faWeixin, faPinterest, faSnapchat, faDiscord,
    faEnvelope, faPhone, faComments, faGlobe, faMapMarkerAlt, faLightbulb, faQuestionCircle, faTruck, faVideo, faStoreAlt
)

interface ChatMessage {
    id: number
    chat_session_id?: number
    message_type: string
    sender_type: "guest" | "agent" | "system" | "user"
    sender_id?: number
    message_text: string
    is_read?: boolean
    created_at: string
}

interface ChatSessionData {
    ulid: string
    guest_identifier?: string
    session_id?: number
    contact_name?: string
}

interface ChatOfflineInfo {
    reason?: string
    today?: {
        day_of_week?: number
        day_name?: string
        is_working_day?: boolean
    }
    next_opening?: {
        day_of_week?: number
        day_name?: string
        start?: string | null
        end?: string | null
        timezone?: string
    } | null
}

type LocalMessageStatus = "sending" | "sent" | "failed"

type LocalChatMessage = ChatMessage & {
    _tempId?: string
    _status?: LocalMessageStatus
}

interface ContactOption {
    icon: string[] | null
    label: string
    url: string
    appointmentTypeId?: number
    isMerlin?: boolean
}

/*
 * The widget also runs outside Iris, in the Shopify embedded app, where there is no website
 * layout to read the shop from and sessions are opened through a route that knows the
 * merchant. Both are passed in there; everywhere else they keep coming from Iris.
 */
const props = withDefaults(
    defineProps<{
        shopId?: number | null
        createSessionUrl?: string | null
        docked?: boolean
        active?: boolean
    }>(),
    {
        shopId: null,
        createSessionUrl: null,
        docked: false,
        active: false,
    }
)

const emit = defineEmits<{
    (e: "unread", count: number): void
    (e: "requestOpen"): void
}>()

const layout: any = inject("layout", {})
const { assistant } = useShoppingAssistant()
const isMerlinShown = ref(true)
const isMerlinDirect = ref(false)
const baseUrl = layout?.appUrl ?? ""
const isStorefrontWidget = layout?.app?.name === "chat-widget"
const panelGapAboveButton = isStorefrontWidget ? 96 : 88

const shopId = computed(() => props.shopId ?? layout?.iris?.shop?.id)

const isClient = typeof window !== "undefined"

const open = ref(false)
const buttonRef = ref<HTMLElement | null>(null)
const panelRef = ref<HTMLElement | null>(null)

const loading = ref(false)
const isSending = ref(false)
const isInitialLoad = ref(true)
const isLoadingMore = ref(false)

const activeMenu = ref<"chat" | "history">("chat")
const isLoggedIn = ref(false)

const messagesLocal = ref<LocalChatMessage[]>([])
const messages = messagesLocal

const chatSession = ref<ChatSessionData | null>(null)

const isRating = ref(false)
const rating = ref(0)

/* history */
const userSessions = ref<any[]>([])
const selectedHistory = ref<any | null>(null)
const isLoadingHistory = ref(false)

/* websocket */
let chatChannel: any = null
let currentChannelName: string | null = null
let websocketInitialized = false

// count notif
const unreadCount = ref(0)
const unreadMessageIds = new Set<number>()

const soundUrl = buildStorageUrl("sound/notification.mp3", baseUrl)

const { width } = useWindowSize()
const isMobile = computed(() => width.value < 640)
const isFullHeight = computed(() => isMobile.value || !!props.docked)

const page = usePage()

const brandColors: Record<string, string> = {
    whatsapp: "#25D366",
    "facebook-f": "#1877F2",
    "facebook-messenger": "#0084FF",
    instagram: "#E4405F",
    "x-twitter": "#000000",
    telegram: "#26A5E4",
    tiktok: "#000000",
    youtube: "#FF0000",
    "linkedin-in": "#0A66C2",
    line: "#06C755",
    weixin: "#07C160",
    pinterest: "#BD081C",
    snapchat: "#FFFC00",
    discord: "#5865F2",
    'faLightbulb' : "#FFD700",
}

const websiteLogo = computed(() => layout?.iris?.header?.header?.data?.fieldValue?.logo)

const isAtlassianContactOption = (option: ContactOption) =>
    option.url?.toLowerCase().includes("atlassian.net") === true

const isBrokenContactOption = (option: ContactOption) => {
    const url = option.url?.trim() ?? ""

    if (!url) {
        return false
    }

    try {
        return !new URL(url)
    } catch {
        return true
    }
}

const configuredContactOptions = computed<ContactOption[]>(() =>
    ((page.props?.contact_options_panel as ContactOption[]) ?? []).filter(
        (option) => !isAtlassianContactOption(option) && !isBrokenContactOption(option)
    )
)
const isLiveChatOption = (option: ContactOption) => option.isMerlin || (!option.appointmentTypeId && !option.url?.trim())

const appointmentTypes = computed(() => (page.props?.appointment_types as { id: number, name: string, meeting_mode: string }[]) ?? [])
const hasAppointments = computed(() => appointmentTypes.value.length > 0)
const isAppointmentDialogVisible = ref(false)
const selectedAppointmentTypeId = ref<number | null>(null)

const merlinOption = computed<ContactOption | null>(() => layout?.iris?.merlin_mode && layout?.iris?.shopping_assistant
    ? { icon: null, label: ctrans(":name, our AI assistant (answers now)", { name: layout.iris.shopping_assistant.name || "Merlin" }), url: "", isMerlin: true }
    : null)

const contactOptions = computed<ContactOption[]>(() => {
    const humanOptions = configuredContactOptions.value.some(isLiveChatOption)
        ? configuredContactOptions.value
        : [{ icon: ["fal", "comments"], label: ctrans("Livechat"), url: "" }, ...configuredContactOptions.value]
    const options = merlinOption.value ? [merlinOption.value, ...humanOptions] : humanOptions

    if (!hasAppointments.value) {
        return options
    }

    return [
        ...options,
        ...appointmentTypes.value.map((appointmentType) => ({
            icon: ["fal", appointmentType.meeting_mode === "video_call" ? "video" : "store-alt"],
            label: appointmentType.name,
            url: "",
            appointmentTypeId: appointmentType.id,
        })),
    ]
})

const hasContactOptionsPanel = computed(
    () => (page.props?.show_contact_options_panel === true && configuredContactOptions.value.length > 0) || hasAppointments.value
)

const activeView = ref<"show_contact_options_panel" | "chat">("chat")
const hasOpenedLiveChat = ref(false)

const showContactOptions = computed(
    () => hasContactOptionsPanel.value && activeView.value === "show_contact_options_panel"
)

const contactOptionIcon = (option: ContactOption) => option.icon ?? faComments

const contactOptionColor = (option: ContactOption) =>
    brandColors[option.icon?.[1] ?? ""] ?? brandColor.value

if (isClient) {
    watch(open, (val) => {
        if (isMobile.value) {
            document.body.style.overflow = val ? "hidden" : ""
        }
    })
}

const syncLoginState = () => {
    try {
        const iris = JSON.parse(window?.localStorage?.getItem("iris") ?? "{}")
        isLoggedIn.value = iris?.is_logged_in === true
    } catch {
        isLoggedIn.value = false
    }
}

const saveChatSession = (sessionData: ChatSessionData) => {
    localStorage.setItem(
        "chat",
        JSON.stringify({ ...sessionData, saved_at: new Date().toISOString() })
    )
}

const loadChatSession = () => {
    try {
        const raw = localStorage.getItem("chat")
        if (!raw) return null
        const parsed = JSON.parse(raw)
        return parsed?.ulid ? parsed : null
    } catch {
        return null
    }
}

const createSession = async (): Promise<ChatSessionData | null> => {
    syncLoginState()

    const existing = loadChatSession()
    if (existing) {
        chatSession.value = existing
        return existing
    }

    loading.value = true
    try {
        const payload: any = {
            language_id: 68,
            priority: "normal",
            shop_id: shopId.value,
        }

        if (isLoggedIn.value && layout.user?.id) {
            payload.web_user_id = layout.user?.id
        }

        const res = await axios.post(
            props.createSessionUrl ?? `${baseUrl}/app/api/chats/sessions`,
            payload
        )
        if (res.data?.data?.ulid) {
            saveChatSession(res.data.data)
            chatSession.value = res.data.data
            return res.data.data
        }
        return null
    } finally {
        loading.value = false
    }
}

const markAsRead = async () => {
    if (!chatSession.value?.ulid) return
    try {
        const requestFrom = isLoggedIn.value ? "user" : "guest"
        await axios.post(`${baseUrl}/app/api/chats/read`, {
            session_ulid: chatSession.value.ulid,
            request_from: requestFrom,
        })
    } catch (e) {
        console.error("Failed to mark read", e)
    }
}

const assignedAgent = ref<string | null>(null)

const getMessages = async (loadMore = false) => {
    if (!chatSession.value?.ulid) return

    try {
        if (loadMore) isLoadingMore.value = true

        const requestFrom = isLoggedIn.value ? "user" : "guest"
        let url = `${baseUrl}/app/api/chats/sessions/${chatSession.value.ulid}/messages?request_from=${requestFrom}`

        if (loadMore && messagesLocal.value.length) {
            url += `&cursor=${messagesLocal.value[0].created_at}&limit=100`
        }

        const res = await axios.get(url)

        assignedAgent.value = res.data?.data?.assigned_agent ?? null

        const fetched =
            res.data?.data?.messages?.map((m: ChatMessage) => ({
                ...m,
                _status: "sent",
            })) ?? []

        if (!loadMore) {
            messagesLocal.value = fetched
        } else {
            messagesLocal.value.unshift(...fetched)
        }

        const sessionStatus = res.data?.data?.session_status

        if (sessionStatus === "closed" && !loadMore && fetched.length === 0) {
            await startNewSession()
            return
        }

        if (sessionStatus === "closed") {
            isRating.value = true
            rating.value = res.data?.data?.rating ?? 0
        } else {
            isRating.value = false
            rating.value = 0
        }
    } finally {
        isLoadingMore.value = false
    }
}

const sendMessage = async ({
    text,
    type,
    files,
}: {
    text: string
    type: "text" | "image" | "file"
    files?: File[]
}) => {
    if (!chatSession.value?.ulid) return
    const tempId = `tmp-${crypto.randomUUID()}`

    const localMessage: LocalChatMessage = {
        id: -1,
        _tempId: tempId,
        message_text: text ?? "",
        message_type: type,
        media_url:
            type === "image" && files?.[0] ? URL.createObjectURL(files[0]) : null,
        sender_type: isLoggedIn.value ? "user" : "guest",
        created_at: new Date().toISOString(),
        _status: "sending",
    }
    messagesLocal.value.push(localMessage)

    try {
        const formData = new FormData()
        formData.append("message_text", text ?? "")
        formData.append("message_type", type)
        formData.append("sender_type", isLoggedIn.value ? "user" : "guest")
        formData.append("page_url", window.location.href)
        if (isLoggedIn.value && layout.user?.id) {
            formData.append("sender_id", layout.user.id)
        }
        if (files?.length === 1) {
            formData.append(type === "image" ? "image" : "file", files[0])
        } else {
            files?.forEach((file) => formData.append("attachments[]", file))
        }

        await axios.post(
            `${baseUrl}/app/api/chats/messages/${chatSession.value.ulid}/send`,
            formData
        )

        const index = messagesLocal.value.findIndex((m) => m._tempId === tempId)
        if (index !== -1) {
            messagesLocal.value[index]._status = "sent"
            messagesLocal.value.splice(index, 1)
        }
    } catch {
        const index = messagesLocal.value.findIndex((m) => m._tempId === tempId)
        if (index !== -1) {
            messagesLocal.value[index]._status = "failed"
        }
    }
}

const stopChatWebSocket = () => {
    if (currentChannelName && window.Echo) {
        window.Echo.leave(currentChannelName)
    }
    chatChannel = null
    websocketInitialized = false
}

const initWebSocket = () => {
    if (!chatSession.value?.ulid || !window.Echo) return

    const channelName = `chat-session.${chatSession.value.ulid}`

    if (currentChannelName === channelName && websocketInitialized) return

    stopChatWebSocket()

    currentChannelName = channelName
    chatChannel = window.Echo.channel(channelName)
    websocketInitialized = true

    bindConnectionRecovery()

    const notifiedMessageIds = new Set<number>()

    // An agent took a message back: the words go at once, the fact that something was
    // withdrawn stays, so nothing disappears from under the customer unexplained.
    chatChannel.listen(".message.retracted", (e: any) => {
        const msg: any = messagesLocal.value.find((m) => String(m.id) === String(e?.id))
        if (msg) {
            msg.message_text = null
            msg.original = null
            msg.translations = []
            msg.is_retracted = true
            msg.retracted_at = e?.retracted_at ?? new Date().toISOString()
            msg.retraction_reason = e?.retraction_reason ?? null
        }
    })

    chatChannel.listen(".message", (e: any) => {
        const msg = e.message
        if (!msg) return

        messagesLocal.value = messagesLocal.value.filter(
            (m) => !(m._status === "sending" && m.sender_type === msg.sender_type)
        )

        const index = messagesLocal.value.findIndex(
            (m) => m.id === msg.id
        )

        const isNewMessage = index === -1

        if (index !== -1) {
            messagesLocal.value[index] = {
                ...messagesLocal.value[index],
                ...msg,
                _status: "sent",
            }
        } else {
            messagesLocal.value.push({
                ...msg,
                _status: "sent",
            })
        }

        if (
            isNewMessage &&
            msg.sender_type === "agent" &&
            !msg.is_read
        ) {
            unreadMessageIds.add(msg.id)
            unreadCount.value = unreadMessageIds.size
        }

        if (
            isNewMessage &&
            msg.sender_type === "agent" &&
            !notifiedMessageIds.has(msg.id)
        ) {
            playNotificationSoundFile(soundUrl)
            notifiedMessageIds.add(msg.id)
            markAsRead()
        }

        if (e.session_status === "closed") {
            isRating.value = true
        } else {
            isRating.value = false
            rating.value = 0
        }

        forceScrollBottom()
    })

    chatChannel.listen(".messages.read", (event: any) => {
        if (event.reader_type === "agent") {
            messagesLocal.value.forEach((msg) => {
                if (event.message_ids.includes(msg.id)) {
                    msg.is_read = true
                }
            })
        }
    })
}

const forceScrollBottom = () => {
    setTimeout(() => {
        const el = document.querySelector(".messages-container")
        if (el) el.scrollTop = el.scrollHeight
    }, 120)
}

const initChat = async () => {
    if (!chatSession.value?.ulid) {
        console.error("No session available")
        return
    }
    await getMessages()
    initWebSocket()
    forceScrollBottom()
}

let boundConnection: any = null
const onSocketConnected = () => reconcileChat()
const bindConnectionRecovery = () => {
    if (boundConnection) return
    const connection = window.Echo?.connector?.pusher?.connection
    if (!connection) return
    connection.bind("connected", onSocketConnected)
    boundConnection = connection
}

const refreshMessages = async () => {
    try {
        await getMessages()
    } catch (error) {
        if (!axios.isAxiosError(error)) {
            throw error
        }
        console.error("Failed to refresh messages", error)
    }
}

const reconcileChat = async () => {
    if (!chatSession.value?.ulid) return
    websocketInitialized = false
    initWebSocket()
    await refreshMessages()
}

const onChatVisibilityChange = () => {
    if (document.visibilityState === "visible") reconcileChat()
}
const onChatWindowFocus = () => reconcileChat()
const onChatWindowOnline = () => reconcileChat()
const onChatPageShow = (event: PageTransitionEvent) => {
    if (event.persisted) reconcileChat()
}
let chatPollTimer: ReturnType<typeof setInterval> | null = null

// The agent sees whether the customer is still on the site: a beat while any of its pages is
// open, and a last one as the page goes. The server says when the conversation stops taking them.
let presenceTimer: ReturnType<typeof setInterval> | null = null
const presenceUlid = () => chatSession.value?.ulid ?? loadChatSession()?.ulid ?? null
const presenceUrl = (ulid: string) => `${baseUrl}/app/api/chats/sessions/${ulid}/presence`
const stopPresence = () => {
    if (presenceTimer) clearInterval(presenceTimer)
    presenceTimer = null
}
const sendPresence = async () => {
    const ulid = presenceUlid()
    if (!ulid) return

    try {
        const { data } = await axios.post(presenceUrl(ulid))
        if (!data?.tracking) stopPresence()
    } catch {
        // A missed beat is recovered by the next one.
    }
}
const startPresence = () => {
    if (presenceTimer || !presenceUlid()) return

    presenceTimer = setInterval(sendPresence, 60_000)
    sendPresence()
}
const onPresenceVisible = () => {
    if (document.visibilityState === "visible" && presenceTimer) sendPresence()
}
const onPresencePageHide = () => {
    const ulid = presenceUlid()
    if (ulid && presenceTimer) navigator.sendBeacon(presenceUrl(ulid), new URLSearchParams({ left: "1" }))
}
watch(() => chatSession.value?.ulid, (ulid) => {
    if (ulid) startPresence()
})

const statusChat = ref(false)
const chatHours = ref({
    start: '',
    end: ''
})
const chatOfflineInfo = ref<ChatOfflineInfo | null>(null)

const isUser = ref<boolean>(false)
const isCheckingStatus = ref(false)

const isMenuOpen = ref(false)
const menuRef = ref<HTMLElement | null>(null)
const showCloseConfirm = ref(false)
const isClosingSession = ref(false)

const closeSession = async () => {
    if (!chatSession.value?.ulid) return

    isClosingSession.value = true
    try {
        const res = await axios.put(
            `${baseUrl}/app/api/chats/sessions/${chatSession.value.ulid}/close`
        )

        if (!res.data?.success) {
            throw new Error(res.data?.message ?? "Failed to close chat session")
        }

        isRating.value = true
        showCloseConfirm.value = false
        isMenuOpen.value = false

        notify({
            title: ctrans("Success"),
            text: res.data?.message ?? ctrans("Chat session closed successfully"),
            type: "success",
        })
    } catch (e: any) {
        notify({
            title: ctrans("Something went wrong"),
            text:
                e?.response?.data?.message ??
                e?.message ??
                ctrans("Failed to close chat session"),
            type: "error",
        })
    } finally {
        isClosingSession.value = false
    }
}
const startChat = async () => {
    isCheckingStatus.value = true
    try {
        let session = loadChatSession()

        if (!session) {
            session = await createSession()
            if (!session) return
        } else {
            chatSession.value = session
        }
        await checkChatStatus(session.ulid)

        if (statusChat.value) {
            await initChat()
        }

    } catch (e) {
        console.error("Chat status fetch failed", e)
    } finally {
        isCheckingStatus.value = false
    }
}

const selectContactOption = async (option: ContactOption) => {
    if (option.isMerlin) {
        isMerlinShown.value = true
        isMerlinDirect.value = true
        activeView.value = "chat"
        hasOpenedLiveChat.value = true
        return
    }

    if (option.appointmentTypeId) {
        selectedAppointmentTypeId.value = option.appointmentTypeId
        isAppointmentDialogVisible.value = true
        return
    }

    if (!isLiveChatOption(option)) {
        window.open(option.url, "_blank", "noopener,noreferrer")
        return
    }

    activeView.value = "chat"
    hasOpenedLiveChat.value = true
    await startChat()
}

const leaveMessageInsteadOfMerlin = async () => {
    isMerlinShown.value = false
    if (isMerlinDirect.value) {
        isMerlinDirect.value = false
        await startChat()
    }
}

const backToContactOptions = () => {
    activeView.value = "show_contact_options_panel"
    isMerlinDirect.value = false
    hasOpenedLiveChat.value = false
}

const toggle = async () => {
    open.value = !open.value
    if (open.value) {
        unreadMessageIds.clear()
        unreadCount.value = 0

        if (hasContactOptionsPanel.value && !hasOpenedLiveChat.value) {
            activeView.value = "show_contact_options_panel"
            return
        }

        activeView.value = "chat"
        await startChat()
    }
}

const loadUserSessions = async () => {
    if (!layout?.user?.id) return
    isLoadingHistory.value = true
    try {
        const res = await axios.get(`${baseUrl}/app/api/chats/sessions`, {
            params: { web_user_id: layout.user.id },
        })
        userSessions.value = res.data?.data?.sessions ?? []
    } finally {
        isLoadingHistory.value = false
    }
}

const openSessionFromHistory = async (ulid: string) => {
    stopChatWebSocket()
    messages.value = []
    isRating.value = false
    chatSession.value = { ulid }
    localStorage.setItem("chat", JSON.stringify({ ulid, saved_at: new Date().toISOString() }))
    await getMessages(false)
    initWebSocket()
    forceScrollBottom()
}

const checkChatStatus = async (sessionUlid: string, isRetry = false) => {
    isCheckingStatus.value = true

    try {
        const res = await axios.get(`${baseUrl}/app/api/chats/status`, {
            params: {
                shop_id: shopId.value,
                ulid: sessionUlid
            },
        })

        const config = res.data.chat_config

        statusChat.value = config?.is_online ?? false
        isUser.value = config?.is_metadata ?? false
        chatOfflineInfo.value = config?.offline_info ?? null

        if (config?.schedule) {
            chatHours.value = {
                start: config.schedule.start,
                end: config.schedule.end
            }
        } else {
            chatHours.value = {
                start: '',
                end: ''
            }
        }

    } catch (e: any) {
        if (!isRetry && [404, 422].includes(e?.response?.status)) {
            localStorage.removeItem("chat")
            const freshSession = await createSession()
            if (freshSession) {
                await checkChatStatus(freshSession.ulid, true)
                return
            }
        }
        console.error("Chat status fetch failed", e)
        statusChat.value = false
        chatOfflineInfo.value = null
    } finally {
        isCheckingStatus.value = false
    }
}


const startNewSession = async () => {
    localStorage.removeItem("chat")
    stopChatWebSocket()
    messages.value = []
    isRating.value = false

    const session = await createSession()
    if (!session) return

    await checkChatStatus(session.ulid)

    if (statusChat.value) {
        await getMessages()
        initWebSocket()
        forceScrollBottom()
    }
}

const handleOfflineSession = (sessionData: ChatSessionData) => {
    chatSession.value = sessionData
    saveChatSession(sessionData)
}

const openSession = async (ulid: string) => {
    const previousUlid = chatSession.value?.ulid

    const sessionData: ChatSessionData & { saved_at: string } = {
        ulid,
        saved_at: new Date().toISOString(),
    }

    localStorage.setItem("chat", JSON.stringify(sessionData))

    chatSession.value = sessionData

    if (!open.value || previousUlid !== ulid) {
        open.value = true
        activeView.value = "chat"
        hasOpenedLiveChat.value = true
        await startChat()
    }
    emit("requestOpen")
}

const handleChatFromUrl = async () => {
    const params = new URLSearchParams(window.location.search)
    const sessionUlid = params.get("chat_session")

    if (!sessionUlid) return

    const cleanUrl = window.location.origin + window.location.pathname
    window.history.replaceState({}, document.title, cleanUrl)

    await openSession(sessionUlid)
}

const onOpenChatEvent = (event: Event) => {
    const ulid = (event as CustomEvent<{ ulid?: string }>).detail?.ulid
    if (typeof ulid === "string" && ulid) {
        openSession(ulid)
    }
}

watch(activeMenu, (v) => v === "history" && loadUserSessions())

onMounted(() => {
    syncLoginState()
    window.addEventListener("storage", syncLoginState)

    document.addEventListener("visibilitychange", onChatVisibilityChange)
    window.addEventListener("focus", onChatWindowFocus)
    window.addEventListener("online", onChatWindowOnline)
    window.addEventListener("pageshow", onChatPageShow)
    document.addEventListener("visibilitychange", onPresenceVisible)
    window.addEventListener("pagehide", onPresencePageHide)
    ;(window as any).irisChatWidgetMounted = true
    window.addEventListener("iris-open-chat", onOpenChatEvent)
    startPresence()


    chatPollTimer = setInterval(() => {
        if (open.value && chatSession.value?.ulid && document.visibilityState === "visible") {
            refreshMessages()
        }
    }, 25000)

    handleChatFromUrl()

    /*
     * Composed path rather than the target: when the widget runs inside a shadow root the event
     * is retargeted to the host by the time it reaches the document, so every click on the panel
     * reads as a click outside it and shuts the panel the moment anyone tries to type.
     */
    const isInside = (element: HTMLElement | null | undefined, event: Event): boolean => {
        if (!element) {
            return false
        }

        const path = typeof event.composedPath === "function" ? event.composedPath() : []

        return path.length ? path.includes(element) : element.contains(event.target as Node)
    }

    document.addEventListener("mousedown", (e) => {
        if (isMenuOpen.value && menuRef.value && !isInside(menuRef.value, e)) {
            isMenuOpen.value = false
        }

        if (
            !props.docked &&
            open.value &&
            panelRef.value &&
            !isInside(panelRef.value, e) &&
            !isInside(buttonRef.value, e)
        ) {
            open.value = false
        }
    })
})

onBeforeUnmount(() => {
    stopChatWebSocket()
    document.removeEventListener("visibilitychange", onChatVisibilityChange)
    window.removeEventListener("focus", onChatWindowFocus)
    window.removeEventListener("online", onChatWindowOnline)
    window.removeEventListener("pageshow", onChatPageShow)
    document.removeEventListener("visibilitychange", onPresenceVisible)
    window.removeEventListener("pagehide", onPresencePageHide)
    window.removeEventListener("iris-open-chat", onOpenChatEvent)
    ;(window as any).irisChatWidgetMounted = false
    stopPresence()
    if (chatPollTimer) clearInterval(chatPollTimer)
    if (boundConnection) {
        boundConnection.unbind("connected", onSocketConnected)
        boundConnection = null
    }
})

defineExpose({
    messages,
    sendMessage,
    chatSession,
    loading,
    isInitialLoad,
    isLoadingMore,
})

const bundle = useBundle()
const brandColor = computed(() => layout?.iris?.theme?.color?.[4] ?? layout?.app?.theme?.[4])
const brandTextColor = computed(() => layout?.iris?.theme?.color?.[5] ?? layout?.app?.theme?.[5])
const floatingButtonsDrag = useFloatingButtonsDrag(layout)
const floatingPanelStyle = computed(() => isMobile.value || props.docked ? undefined : {
    bottom: `${panelGapAboveButton + floatingButtonsDrag.offset.value}px`,
    maxHeight: `calc(100dvh - ${panelGapAboveButton + 16 + floatingButtonsDrag.offset.value}px)`,
})

const onChatButtonClick = () => {
    if (floatingButtonsDrag.wasJustDragged()) {
        return
    }
    toggle()
}

watch(() => props.active, async (isActive) => {
    if (props.docked && !!isActive !== open.value) {
        await toggle()
    }
}, { immediate: true })

watch(unreadCount, (count) => emit("unread", count), { immediate: true })

const waitForElement = (selector: string, cb: (el: HTMLElement) => void) => {
    if (!isClient) return

    const run = () => {
        const el = document.querySelector<HTMLElement>(selector)
        if (el) {
            cb(el)
            return true
        }
        return false
    }

    if (run()) return

    let tries = 0
    const interval = setInterval(() => {
        if (run() || ++tries > 50) {
            clearInterval(interval)
        }
    }, 200)
}

if (isClient) {
    watch(
        [() => bundle.open.value],
        () => {
            waitForElement('#jsd-widget', (widget) => {
                widget.style.setProperty(
                    'right',
                    props.docked
                        ? 'calc(var(--iris-side-width, 0px) + 1rem)'
                        : bundle.open.value ? '420px' : '16px',
                    'important'
                )
            })
        },
        { immediate: true }
    )
}
</script>

<template>
    <div>
        <button v-if="!docked" ref="buttonRef" :aria-label="ctrans('Open chat')" :aria-expanded="open" class="fixed z-[60] flex items-center justify-center rounded-full shadow-lg buttonPrimary transition-[right,background-color] duration-300 touch-none focus:outline-none" :class="[bundle.open.value ? 'right-[470px]' : 'right-3', isStorefrontWidget ? 'w-14 h-14' : 'w-12 h-12']"
            :style="{ bottom: `${24 + floatingButtonsDrag.offset.value}px` }"
            @pointerdown="floatingButtonsDrag.onPointerDown"
            @pointermove="floatingButtonsDrag.onPointerMove"
            @pointerup="floatingButtonsDrag.onPointerUp"
            @pointercancel="floatingButtonsDrag.onPointerUp"
            @click="onChatButtonClick">
            <FontAwesomeIcon :icon="open && showContactOptions ? faXmark : faComments" :class="isStorefrontWidget ? 'text-xl' : 'text-base'"
                fixed-width aria-hidden="true" />
            <span v-if="unreadCount > 0" class="absolute -top-1.5 -right-1.5 min-w-[18px] h-[18px] px-1
               bg-white text-gray-800 text-[11px] font-semibold shadow
               rounded-full flex items-center justify-center">
                {{ unreadCount }}
            </span>
        </button>

        <transition enter-active-class="transition duration-150" enter-from-class="opacity-0 scale-95"
            enter-to-class="opacity-100 scale-100" leave-active-class="transition duration-150"
            leave-from-class="opacity-100 scale-100" leave-to-class="opacity-0 scale-95" id="contact-options">
            <div v-if="open && showContactOptions" ref="panelRef" :style="floatingPanelStyle"
                class="flex flex-col overflow-hidden bg-white" :class="docked
                    ? 'h-full w-full pt-3'
                    : isMobile
                    ? 'fixed z-[70] shadow-xl inset-0 h-[100dvh]'
                    : ['fixed z-[70] shadow-xl w-[350px] rounded-2xl',
                        bundle.open.value ? 'right-[430px]' : 'right-3'
                    ]">
                <div class="relative shrink-0 px-6 pb-16" :class="isMobile
                    ? 'pt-[calc(env(safe-area-inset-top)+1.5rem)]'
                    : 'pt-6'" :style="{
                        backgroundColor: brandColor,
                        color: brandTextColor,
                    }">
                    <button v-if="isMobile" @click="open = false"
                        class="absolute right-4 top-[calc(env(safe-area-inset-top)+1rem)] w-8 h-8 flex items-center justify-center rounded-md hover:bg-black/10">
                        <FontAwesomeIcon :icon="faXmark" class="w-4 h-4" fixed-width />
                    </button>

                    <Image v-if="websiteLogo?.image?.source" :src="websiteLogo.image.source"
                        :alt="websiteLogo?.alt ?? ''" class="h-10 w-auto" />

                    <h2 class="mt-8 text-3xl font-bold leading-none">
                        {{ ctrans("Hello") }}
                    </h2>
                    <p class="mt-3 text-sm font-semibold">
                        {{ ctrans("Contact us through any of the following channels:") }}
                    </p>
                </div>

                <div class="relative z-10 -mt-10 flex min-h-0 flex-1 px-4 pb-4">
                    <div class="flex min-h-0 w-full flex-col rounded-xl bg-white shadow-lg ring-1 ring-black/5">
                        <p class="shrink-0 px-4 pb-1 pt-3 text-sm text-gray-400">
                            {{ ctrans("Select") }}
                        </p>

                        <div class="min-h-0 flex-1 overflow-y-auto pb-2" :class="isFullHeight ? '' : 'max-h-[300px]'">
                            <button v-for="(contactOption, index) in contactOptions" :key="index"
                                @click="selectContactOption(contactOption)"
                                class="flex w-full items-center gap-3 px-4 py-2.5 text-left transition hover:bg-gray-50">
                                <AssistantIcon v-if="contactOption.isMerlin" mono class="text-lg"
                                    :style="{ color: contactOptionColor(contactOption), width: '1.25em', height: '1.25em' }" />
                                <FontAwesomeIcon v-else :icon="contactOptionIcon(contactOption)" class="text-lg" fixed-width
                                    :style="{ color: contactOptionColor(contactOption) }" aria-hidden="true" />
                                <span class="text-sm text-gray-800">{{ contactOption.label }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </transition>

        <transition enter-active-class="transition duration-150" enter-from-class="opacity-0 scale-95"
            enter-to-class="opacity-100 scale-100" leave-active-class="transition duration-150"
            leave-from-class="opacity-100 scale-100" leave-to-class="opacity-0 scale-95" id="chat">
            <div v-if="open && !showContactOptions" ref="panelRef" :style="floatingPanelStyle" class="bg-[#f6f6f7] flex flex-col" :class="docked
                ? 'h-full w-full'
                : isMobile
                ? 'fixed z-[70] border shadow-xl inset-0 rounded-none h-[100dvh]'
                : ['fixed z-[70] border shadow-xl w-[350px] rounded-md',
                    bundle.open.value ? 'right-[430px]' : 'right-3'
                ]">
                <!-- header -->
                <div class="flex items-center px-4 border-b bg-white" :class="isMobile
                    ? 'pt-[calc(env(safe-area-inset-top)+0.5rem)] pb-3'
                    : 'py-3'">
                    <button v-if="hasContactOptionsPanel" @click="backToContactOptions"
                        :aria-label="ctrans('Back')"
                        class="-ml-2 mr-1 w-8 h-8 flex items-center justify-center rounded-md hover:bg-gray-100">
                        <FontAwesomeIcon :icon="faChevronLeft" class="w-3.5 h-3.5" fixed-width />
                    </button>

                    <span class="text-sm font-semibold">
                        {{ ctrans("Chat Support") }}
                    </span>

                    <div class="flex-1"></div>

                    <div class="flex items-center gap-3">

                        <template v-if="isLoggedIn">
                            <button v-for="m in ['chat', 'history']" :key="m" @click="activeMenu = m"
                                class="px-3 py-1.5 rounded-md text-xs transition" :class="activeMenu === m
                                    ? 'text-white shadow-sm'
                                    : 'bg-gray-200 text-gray-600 hover:bg-gray-300'" :style="activeMenu === m
                                        ? {
                                            backgroundColor: brandColor,
                                            color: brandTextColor,
                                        }
                                        : {}">
                                {{ ctrans(m === 'chat' ? 'Chat' : 'History') }}
                            </button>
                        </template>

                        <div v-if="activeMenu === 'chat' && statusChat && chatSession?.ulid && !isRating"
                            class="relative" ref="menuRef">
                            <button @click.stop="isMenuOpen = !isMenuOpen"
                                class="w-8 h-8 flex items-center justify-center rounded-md hover:bg-gray-100">
                                <FontAwesomeIcon :icon="faEllipsisVertical" class="w-4 h-4" fixed-width />
                            </button>

                            <div v-if="isMenuOpen"
                                class="absolute right-0 mt-2 w-56 bg-white border rounded-md shadow z-50">
                                <button @click="isMenuOpen = false; showCloseConfirm = true"
                                    class="menu-item text-red-600">
                                    <FontAwesomeIcon :icon="faTimesCircle" fixed-width />
                                    {{ ctrans("Close Chat Session") }}
                                </button>
                            </div>
                        </div>

                        <button v-if="isMobile" @click="open = false"
                            class="w-8 h-8 flex items-center justify-center rounded-md hover:bg-gray-100">
                            <FontAwesomeIcon :icon="faXmark" class="w-4 h-4" fixed-width />
                        </button>

                    </div>
                </div>

                <div class="flex-1 min-h-0 flex flex-col">
                    <div v-if="isCheckingStatus" class="flex flex-col items-center bg-white">
                        <FontAwesomeIcon :icon="faSpinner" class="animate-spin text-2xl" fixed-width />
                        <span class="text-sm">{{ ctrans("Connecting...") }}</span>
                    </div>

                    <MessageArea v-if="activeMenu == 'chat' && !isCheckingStatus && statusChat && !isMerlinDirect"
                        :messages="messagesLocal" :session="chatSession" :loading="loading" :isRating="isRating"
                        :rating="rating" :isUser="isUser" :isLoggedIn="isLoggedIn" :fullHeight="isFullHeight" @send-message="sendMessage"
                        @reload="(loadMore: any) => getMessages(loadMore)" @mounted="forceScrollBottom"
                        @new-session="startNewSession" :assignedAgent="assignedAgent" />

                    <MerlinChat v-if="activeMenu == 'chat' && assistant && isMerlinShown && (isMerlinDirect || (!isCheckingStatus && !statusChat))"
                        class="flex-1 min-h-0" @leave-message="leaveMessageInsteadOfMerlin" />

                    <OfflineChatForm v-else-if="activeMenu == 'chat' && !isCheckingStatus && !statusChat"
                        :hours="chatHours" :offlineInfo="chatOfflineInfo" :session="chatSession" :isLoggedIn="isLoggedIn"
                        :shopId="shopId" @session-created="handleOfflineSession" @ask-merlin="isMerlinShown = true" />

                    <div v-if="activeMenu === 'history'" :class="isFullHeight
                        ? 'flex-1 min-h-0 bg-gray-50 scroll-smooth flex flex-col'
                        : 'bg-gray-50 scroll-smooth min-h-[350px] max-h-[calc(100vh-400px)] flex flex-col'">
                        <MessageHistory v-if="selectedHistory" :sessionUlid="selectedHistory.ulid"
                            :session="selectedHistory" @back="selectedHistory = null" viewerType="user" />

                        <div v-else>
                            <HistoryChatList :data="userSessions" :loading="isLoadingHistory"
                                @click-session="selectedHistory = $event" />
                        </div>
                    </div>
                </div>
            </div>
        </transition>

        <TransitionRoot as="template" :show="showCloseConfirm">
            <Dialog class="relative z-[80]" @close="showCloseConfirm = false">
                <TransitionChild as="template" enter="ease-out duration-150" enter-from="opacity-0"
                    enter-to="opacity-100" leave="ease-in duration-100" leave-from="opacity-100" leave-to="opacity-0">
                    <div class="fixed inset-0 bg-gray-500/75 transition-opacity" />
                </TransitionChild>

                <div class="fixed inset-0 z-10 w-screen overflow-y-auto">
                    <div class="flex min-h-full items-center justify-center p-4 text-center sm:p-0">
                        <TransitionChild as="template" enter="ease-out duration-150"
                            enter-from="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                            enter-to="opacity-100 translate-y-0 sm:scale-100" leave="ease-in duration-100"
                            leave-from="opacity-100 translate-y-0 sm:scale-100"
                            leave-to="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95">
                            <DialogPanel
                                class="relative transform rounded-lg bg-white px-4 pt-5 pb-4 text-left shadow-xl transition-all sm:my-8 sm:w-full sm:max-w-md sm:p-6">
                                <div class="sm:flex sm:items-start">
                                    <div
                                        class="mx-auto flex size-12 shrink-0 items-center justify-center rounded-full bg-red-100 sm:mx-0 sm:size-10">
                                        <FontAwesomeIcon :icon="faTimesCircle" class="text-red-600" fixed-width />
                                    </div>

                                    <div class="mt-3 text-center sm:mt-0 sm:ml-4 sm:text-left">
                                        <DialogTitle as="h3" class="text-base font-semibold">
                                            {{ ctrans("Close Chat Session") }}
                                        </DialogTitle>
                                        <div class="mt-2">
                                            <p class="text-sm text-gray-500">
                                                {{ ctrans("Are you sure you want to close this chat session?") }}
                                            </p>
                                        </div>

                                        <div class="mt-5 flex flex-row-reverse gap-2">
                                            <Button type="red" :loading="isClosingSession"
                                                :label="ctrans('Close Session')" @click="closeSession" />
                                            <Button type="tertiary" :label="ctrans('Cancel')"
                                                @click="showCloseConfirm = false" />
                                        </div>
                                    </div>
                                </div>
                            </DialogPanel>
                        </TransitionChild>
                    </div>
                </div>
            </Dialog>
        </TransitionRoot>

        <AppointmentDialog v-if="hasAppointments" v-model:visible="isAppointmentDialogVisible" :appointmentTypeId="selectedAppointmentTypeId" />
    </div>
</template>

<style scoped>
.menu-item {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 10px 16px;
    width: 100%;
    font-size: 14px;
}

.menu-item:hover {
    background: #f3f4f6;
}

.buttonPrimary {
    background-color: v-bind("`color-mix(in srgb, ${brandColor} 90%, transparent)`") !important;
    color: v-bind("brandTextColor") !important;

    &:hover {
        background-color: v-bind("`color-mix(in srgb, ${brandColor} 85%, black)`"
        ) !important;
    }

    &:focus-visible {
        box-shadow: 0 0 0 2px white, 0 0 0 4px v-bind("brandColor") !important;
    }
}
</style>
