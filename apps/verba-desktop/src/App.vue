<script setup lang="ts">
import { computed, onMounted, watch } from "vue"
import ChatPane from "./components/ChatPane.vue"
import ConversationList from "./components/ConversationList.vue"
import SignIn from "./components/SignIn.vue"
import TitleBar from "./components/TitleBar.vue"
import VerbaRail from "./components/VerbaRail.vue"
import { startDesktopIntegration, whenPopupIsFollowed } from "./desktop/desktop"
import { useWindowLayout } from "./desktop/windowLayout"
import { resumeSession, session } from "./session/session"
import { openConversation, startVerba, stopVerba, totalUnread } from "./state/verba"

const hasUnread = computed(() => totalUnread.value > 0)
const isSignedIn = computed(() => session.status === "signed-in")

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
        }
    },
)

onMounted(async () => {
    whenPopupIsFollowed((ulid) => void openConversation(ulid))
    await startDesktopIntegration().catch(() => undefined)
    await resumeSession()
})
</script>

<template>
    <div class="window" :class="{ compact: !isSignedIn }">
        <TitleBar :has-unread="hasUnread" :compact="!isSignedIn" />
        <div v-if="session.status === 'starting'" class="starting" />
        <SignIn v-else-if="session.status === 'signed-out'" />
        <div v-else class="workspace">
            <VerbaRail />
            <ConversationList />
            <ChatPane />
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
    background: #ffffff;
}

.workspace {
    flex: 1;
    min-height: 0;
    display: flex;
}
</style>
