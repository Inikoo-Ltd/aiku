<script setup lang="ts">
import { getVersion } from "@tauri-apps/api/app"
import { computed, onMounted, ref, watch } from "vue"
import { canCheckForUpdates, checkForUpdatesNow, installUpdate, updates, type UpdateCheck } from "../desktop/updates"
import { localeTag, t } from "../i18n"
import { faArrowRight, faCheckCircle, faExclamationCircle, faRedo } from "../icons"
import { dayOf } from "../state/messageText"
import { ui } from "../state/ui"
import { openWhatsNew, whatsNewEntries } from "../state/whatsNew"
import Icon from "./Icon.vue"
import VerbaLogo from "./VerbaLogo.vue"

const version = ref("")
const result = ref<UpdateCheck | null>(null)
const isChecking = ref(false)
const entries = whatsNewEntries
const dateOf = (date: string) => new Intl.DateTimeFormat(localeTag(), { day: "numeric", month: "short", year: "numeric" }).format(new Date(`${date}T12:00:00`))

const platform = /Mac/i.test(navigator.userAgent) ? "Mac" : /Linux|X11/i.test(navigator.userAgent) ? "Linux" : "Windows"

const statusText = computed(() => {
    if (updates.isInstalling) {
        return t("Installing Verba :version…", { version: updates.available?.version ?? "" })
    }
    if (updates.available) {
        return t("Verba :version is ready to install.", { version: updates.available.version })
    }
    if (isChecking.value) {
        return t("Checking for updates…")
    }
    if (result.value === "current") {
        return t("You have the latest version.")
    }
    if (result.value === "failed") {
        return t("Verba could not check for updates. Check your connection and try again.")
    }
    if (!canCheckForUpdates) {
        return t("Update checks run in installed copies of Verba only.")
    }
    return updates.lastCheckedAt ? t("Last checked :day.", { day: dayOf(updates.lastCheckedAt.toISOString()) }) : t("Verba checks for updates by itself every few hours.")
})

const statusIcon = computed(() => (updates.available || result.value === "current" ? faCheckCircle : result.value === "failed" ? faExclamationCircle : null))

async function check() {
    if (isChecking.value) {
        return
    }
    isChecking.value = true
    result.value = null
    try {
        result.value = await checkForUpdatesNow()
    } finally {
        isChecking.value = false
    }
}

watch(() => ui.isUpdateCheckWanted, (isWanted) => {
    if (isWanted) {
        ui.isUpdateCheckWanted = false
        void check()
    }
}, { immediate: true })

onMounted(async () => {
    version.value = await getVersion().catch(() => "")
})
</script>

<template>
    <section class="about">
        <h2>{{ t("About Verba") }}</h2>
        <div class="identity">
            <VerbaLogo class="logo" />
            <div>
                <strong>{{ t("Verba for :platform", { platform }) }}</strong>
                <span>{{ t("Version :version", { version: version || "…" }) }}</span>
            </div>
        </div>

        <div class="update" :class="{ ready: !!updates.available, failed: result === 'failed' }">
            <p class="status"><Icon v-if="statusIcon" :icon="statusIcon" /> {{ statusText }}</p>
            <button v-if="updates.available" type="button" class="button primary" :disabled="updates.isInstalling" @click="installUpdate">{{ t("Restart to update") }} <Icon :icon="faArrowRight" /></button>
            <button v-else type="button" class="button" :disabled="isChecking || !canCheckForUpdates" @click="check"><Icon :icon="faRedo" /> {{ isChecking ? t("Checking…") : t("Check for updates") }}</button>
        </div>
        <p v-if="updates.problem" class="problem">{{ updates.problem }}</p>

        <div class="news-title">
            <h3>{{ t("What's new") }}</h3>
            <button type="button" class="link" @click="openWhatsNew(false)">{{ t("Open what's new") }}</button>
        </div>
        <ol class="news">
            <li v-for="entry in entries" :key="entry.version" :class="{ current: entry.version === version }">
                <button type="button" class="news-head" @click="openWhatsNew(entry.version !== version)">
                    <strong>{{ entry.title }}</strong>
                    <span>{{ entry.version }} · {{ dateOf(entry.date) }}<template v-if="entry.version === version"> · {{ t("You have this one") }}</template></span>
                </button>
                <ul>
                    <li v-for="section in entry.sections" :key="section.heading">{{ section.heading }}</li>
                </ul>
            </li>
        </ol>
    </section>
</template>

<style scoped>
.about {
    display: flex;
    flex-direction: column;
    gap: 12px;
    max-width: 640px;
}

h2 {
    margin: 0 0 6px;
    font-size: 20px;
    font-weight: 900;
    letter-spacing: -0.01em;
}

h3 {
    margin: 14px 0 0;
    font-size: 15px;
    font-weight: 800;
}

.identity {
    display: flex;
    align-items: center;
    gap: 14px;
}

.logo {
    font-size: 44px;
}

.identity div {
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.identity strong {
    font-size: 16px;
}

.identity span {
    font-size: 13px;
    color: var(--chat-muted);
    font-variant-numeric: tabular-nums;
}

.update {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    padding: 12px 14px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 10px;
    background: var(--surface-soft);
}

.update.ready {
    border-color: color-mix(in srgb, var(--desk-accent) 50%, var(--chat-line-strong));
}

.status {
    margin: 0;
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 13px;
}

.ready .status .verba-icon {
    color: var(--desk-accent);
}

.update:not(.ready):not(.failed) .status .verba-icon {
    color: #16a34a;
}

.failed .status .verba-icon {
    color: #dc2626;
}

.update .button {
    flex: none;
    gap: 6px;
}

.problem {
    margin: 0;
    font-size: 13px;
    color: #dc2626;
}

.news {
    margin: 0;
    padding: 0;
    list-style: none;
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.news > li {
    padding: 12px 14px;
    border: 1px solid var(--chat-line);
    border-radius: 10px;
}

.news > li.current {
    border-color: color-mix(in srgb, var(--desk-accent) 40%, var(--chat-line));
}

.news-title {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    margin-top: 14px;
}

.news-title h3 {
    margin: 0;
}

.link {
    padding: 0;
    border: none;
    background: none;
    color: var(--link, var(--desk-accent));
    font: inherit;
    font-size: 13px;
    cursor: pointer;
}

.link:hover {
    text-decoration: underline;
}

.news-head {
    width: 100%;
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 12px;
    padding: 0;
    border: none;
    background: none;
    color: inherit;
    font: inherit;
    text-align: left;
    cursor: pointer;
}

.news-head:hover strong {
    text-decoration: underline;
}

.news-head strong {
    font-size: 14px;
}

.news-head span {
    font-size: 12px;
    color: var(--chat-muted);
    white-space: nowrap;
}

.news ul {
    margin: 8px 0 0;
    padding-left: 18px;
    font-size: 13px;
    line-height: 1.5;
    color: var(--chat-text-soft);
}
</style>
