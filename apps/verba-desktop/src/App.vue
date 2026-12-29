<script setup lang="ts">
import { listen } from "@tauri-apps/api/event"
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue"
import ActivityView from "./components/ActivityView.vue"
import CallsView from "./components/CallsView.vue"
import PersonHoverCard from "./components/PersonHoverCard.vue"
import CallWindow from "./components/CallWindow.vue"
import HomeView from "./components/HomeView.vue"
import NotesView from "./components/NotesView.vue"
import SettingsView from "./components/SettingsView.vue"
import SlackSearchView from "./components/SlackSearchView.vue"
import StatusDialog from "./components/StatusDialog.vue"
import { calls } from "./state/calls"
import ChatPane from "./components/ChatPane.vue"
import ConversationList from "./components/ConversationList.vue"
import SearchPopup from "./components/SearchPopup.vue"
import ShortcutsDialog from "./components/ShortcutsDialog.vue"
import SignIn from "./components/SignIn.vue"
import NoticeBubble from "./components/NoticeBubble.vue"
import TitleBar from "./components/TitleBar.vue"
import VerbaRail from "./components/VerbaRail.vue"
import { startDesktopIntegration, whenPopupIsFollowed } from "./desktop/desktop"
import { useWindowLayout } from "./desktop/windowLayout"
import { resumeSession, session, whenClearingSession, whenSigningOut } from "./session/session"
import { orderedRows } from "./state/sidebar"
import { isChatSection, isSameTarget, markActiveRead, markEverythingRead, openTarget, startChatWith, startVerba, stopVerba, totalUnread, verba, type ChatTarget } from "./state/verba"
import { getCurrentWindow } from "@tauri-apps/api/window"
import { searchInChat, ui } from "./state/ui"
import { goBack, goForward } from "./state/navigation"
import { startAutomaticUpdates } from "./desktop/automaticUpdate"
import { startUpdateChecks } from "./desktop/updates"
import UpdateCard from "./components/UpdateCard.vue"
import DownloadCard from "./components/DownloadCard.vue"
import ZoomBubble from "./components/ZoomBubble.vue"
import FilePreview from "./components/FilePreview.vue"
import WhatsNewDialog from "./components/WhatsNewDialog.vue"
import OnlinePanel from "./components/OnlinePanel.vue"
import { onlinePanel } from "./state/onlinePeople"
import CallBar from "./components/CallBar.vue"
import StartedCalls from "./components/StartedCalls.vue"
import { hangUpCallWindow, listenToCallWindows } from "./desktop/callWindows"
import { answerIncoming, declineIncoming } from "./state/calls"
import { showWhatsNewAfterUpdate } from "./state/whatsNew"

whenSigningOut(hangUpCallWindow)
whenClearingSession(stopVerba)

const hasUnread = computed(() => totalUnread.value > 0)
const isSignedIn = computed(() => session.status === "signed-in")

const chatPane = ref<InstanceType<typeof ChatPane> | null>(null)

const NARROW_WINDOW = 1100
const isNarrowWindow = ref(window.innerWidth < NARROW_WINDOW)
const followWindowWidth = () => (isNarrowWindow.value = window.innerWidth < NARROW_WINDOW)
onMounted(() => window.addEventListener("resize", followWindowWidth))
onBeforeUnmount(() => window.removeEventListener("resize", followWindowWidth))

watch(
    () => session.status,
    (status) => {
        if (status !== "starting") {
            void useWindowLayout(status === "signed-in" ? "workspace" : "sign-in")
        }
    },
)

watch(
    () => isSignedIn.value ? session.user?.id ?? null : null,
    (userId, previousUserId) => {
        if (previousUserId) {
            stopVerba()
        }
        if (userId) {
            void startVerba(userId)
            startUpdateChecks()
            startAutomaticUpdates()
            void showWhatsNewAfterUpdate()
        }
    },
)

function moveThroughChats(step: number) {
    const rows = orderedRows.value
    if (!rows.length) {
        return
    }
    const current = rows.findIndex((row) => isSameTarget(row.target, verba.active))
    const next = rows[(current + step + rows.length) % rows.length]
    void openTarget(next.target)
}

function isTypingInAField(event: KeyboardEvent) {
    const element = event.target as HTMLElement | null
    return !!element && (element.tagName === "INPUT" || element.tagName === "TEXTAREA" || element.isContentEditable)
}

function isTypeToFocus(event: KeyboardEvent): boolean {
    if (event.ctrlKey || event.metaKey || event.altKey || event.isComposing || isTypingInAField(event)) {
        return false
    }
    if (event.key.length !== 1 || event.key === " ") {
        return false
    }
    if (ui.isJumpOpen || ui.isShortcutsOpen || document.querySelector(".dialog-backdrop, .floating-panel, .click-catcher")) {
        return false
    }
    return isChatSection(verba.section) && !!verba.active
}

function onKeydown(event: KeyboardEvent) {
    if (!isSignedIn.value) {
        return
    }
    const control = event.ctrlKey || event.metaKey
    if (control && event.key.toLowerCase() === "j") {
        event.preventDefault()
        ui.isJumpOpen = true
    } else if (control && event.key === "/") {
        event.preventDefault()
        ui.isShortcutsOpen = !ui.isShortcutsOpen
    } else if (control && event.key.toLowerCase() === "f" && verba.active) {
        event.preventDefault()
        searchInChat(verba.active)
    } else if (event.altKey && (event.key === "ArrowLeft" || event.key === "ArrowRight") && !isTypingInAField(event)) {
        event.preventDefault()
        void (event.key === "ArrowLeft" ? goBack() : goForward())
    } else if (event.altKey && (event.key === "ArrowUp" || event.key === "ArrowDown")) {
        event.preventDefault()
        moveThroughChats(event.key === "ArrowUp" ? -1 : 1)
    } else if (event.key === "Escape" && event.shiftKey) {
        event.preventDefault()
        void markEverythingRead()
    } else if (event.key === "Escape" && !isTypingInAField(event) && !ui.isJumpOpen && !ui.isShortcutsOpen) {
        markActiveRead()
    } else if (isTypeToFocus(event)) {
        chatPane.value?.focusComposer()
    }
}

onMounted(async () => {
    window.addEventListener("keydown", onKeydown)
    whenPopupIsFollowed((chat) => void openTarget(chat as ChatTarget))
    listenToCallWindows({
        answer: (callUlid, withCamera) => calls.incoming?.ulid === callUlid && void answerIncoming(withCamera).catch(() => undefined),
        decline: (callUlid) => calls.incoming?.ulid === callUlid && void declineIncoming(),
        message: (userId) => {
            void getCurrentWindow().unminimize().then(() => getCurrentWindow().show()).then(() => getCurrentWindow().setFocus()).catch(() => undefined)
            void startChatWith([userId]).catch(() => undefined)
        },
    })
    void listen<string>("go-section", (event) => {
        const section = event.payload
        if (["home", "verbs", "ops", "desks", "activity", "calls", "settings"].includes(section)) {
            verba.section = section as typeof verba.section
        } else if (section === "updates" && isSignedIn.value) {
            ui.isUpdateCheckWanted = true
            verba.section = "settings"
        }
    })
    await startDesktopIntegration().catch(() => undefined)
    await resumeSession()
})

onBeforeUnmount(() => {
    window.removeEventListener("keydown", onKeydown)
})
</script>

<template>
    <div class="window" :class="{ compact: !isSignedIn }">
        <TitleBar :has-unread="hasUnread" :compact="!isSignedIn" />
        <div v-if="session.status === 'starting'" class="starting" />
        <SignIn v-else-if="session.status === 'signed-out'" />
        <div v-else class="workspace">
            <VerbaRail />
            <template v-if="isChatSection(verba.section)">
                <ConversationList v-if="verba.section !== 'alerts'" />
                <ChatPane ref="chatPane" />
            </template>
            <HomeView v-else-if="verba.section === 'home'" />
            <ActivityView v-else-if="verba.section === 'activity'" />
            <SlackSearchView v-else-if="verba.section === 'search'" />
            <CallsView v-else-if="verba.section === 'calls'" />
            <SettingsView v-else-if="verba.section === 'settings'" />
            <NotesView v-else-if="verba.section === 'notes'" />
            <OnlinePanel v-if="onlinePanel.isOpen && !(isNarrowWindow && verba.section === 'notes')" :floating="isNarrowWindow" />
            <CallWindow v-if="calls.active || calls.incoming" />
            <CallBar />
            <StartedCalls />
            <StatusDialog v-if="verba.isStatusDialogOpen" @close="verba.isStatusDialogOpen = false" />
            <PersonHoverCard />
            <SearchPopup v-if="ui.isJumpOpen" @close="ui.isJumpOpen = false" />
            <ShortcutsDialog v-if="ui.isShortcutsOpen" @close="ui.isShortcutsOpen = false" />
            <UpdateCard />
            <DownloadCard />
            <ZoomBubble />
            <FilePreview />
            <NoticeBubble />
            <WhatsNewDialog />
        </div>
    </div>
</template>

<style scoped>
.window {
    position: relative;
    height: 100%;
    display: flex;
    flex-direction: column;
}

.starting {
    flex: 1;
    background: var(--surface);
}

.workspace {
    position: relative;
    flex: 1;
    min-height: 0;
    display: flex;
}
</style>
