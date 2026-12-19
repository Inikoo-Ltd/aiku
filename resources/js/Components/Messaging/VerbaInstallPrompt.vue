<!--
  - Author Louis Perez
  - Created on 01-12-2026-16h-00m
  - GitHub: https://github.com/louis-perez
  - Copyright 2026
  -->

<script setup lang="ts">
import axios from "axios"
import { computed, onMounted, ref } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faBell, faDesktop, faTimes } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import DeskIcon from "@/Components/Messaging/DeskIcon.vue"
import { ctrans } from "@/Composables/useTrans"
import { isOldVerbaWebApp, useVerbaDeviceOffers } from "@/Composables/useVerbaApp"
import { isPhoneOrTablet } from "@/Composables/useWebPushDevice"

library.add(faBell, faDesktop, faTimes)

const DISMISSED_KEY = "verba-install-prompt-dismissed"

const readDismissed = () => {
    try {
        return localStorage.getItem(DISMISSED_KEY) === "1"
    } catch {
        return false
    }
}

const dismissed = ref(readDismissed())
const { offersPush, busy, failed, enable } = useVerbaDeviceOffers()
const showsVerbaDesktop = isOldVerbaWebApp && !isPhoneOrTablet
const visible = computed(() => !showsVerbaDesktop && !dismissed.value && offersPush.value)

const desktopDownloadUrl = ref<string | null>(null)
const ownPlatform = /Windows/i.test(navigator.userAgent) ? "windows" : /Mac/i.test(navigator.userAgent) ? "darwin" : /Linux|X11/i.test(navigator.userAgent) ? "linux" : null
const firstOpenHelp = ownPlatform === "darwin" ? ctrans("On a Mac, if it says Apple could not verify Verba: click Done, open System Settings, then Privacy & Security, scroll down and click Open Anyway.") : ownPlatform === "windows" ? ctrans("On Windows, if it says Windows protected your PC: click More info, then Run anyway.") : null

onMounted(() => {
    if (!showsVerbaDesktop) {
        return
    }
    axios.get(route("grp.chat.staff.desktop.downloads"), { headers: { "X-Background-Request": "1" } })
        .then(({ data }: { data: { downloads: { platform: string; url: string }[] } }) => {
            desktopDownloadUrl.value = data.downloads.find((download) => ownPlatform && download.platform.startsWith(ownPlatform))?.url ?? data.downloads[0]?.url ?? null
        })
        .catch(() => null)
})

const dismiss = () => {
    dismissed.value = true
    try {
        localStorage.setItem(DISMISSED_KEY, "1")
    } catch {
        return
    }
}
</script>

<template>
    <section v-if="showsVerbaDesktop" class="mx-2 my-2 rounded-lg bg-[var(--desk-chip)] px-3 py-2.5 text-[13px] text-[var(--desk-text)]" :aria-label="ctrans('Verba Desktop')">
        <div class="flex items-start gap-2">
            <DeskIcon class="mt-0.5 text-lg" />
            <p class="min-w-0 flex-1 font-bold text-[var(--desk-strong)]">{{ ctrans("Verba is now Verba Desktop") }}</p>
        </div>
        <p class="mt-1">{{ ctrans("This Verba window from Chrome is going away.") }}</p>
        <ol class="mt-1.5 list-decimal space-y-1 pl-4">
            <li>
                {{ ctrans("Download Verba Desktop and install it.") }}
                <a v-if="desktopDownloadUrl" :href="desktopDownloadUrl" target="_blank" rel="noopener" class="mt-1.5 flex w-fit items-center gap-1.5 rounded-md bg-[var(--desk-strong)] px-2.5 py-1 text-xs font-semibold text-[var(--desk-sidebar)]">
                    <FontAwesomeIcon icon="fal fa-desktop" fixed-width aria-hidden="true" />{{ ctrans("Download Verba Desktop") }}
                </a>
            </li>
            <li>
                {{ ctrans("Open Verba Desktop and sign in.") }}
                <span v-if="firstOpenHelp" class="mt-1 block opacity-80">{{ firstOpenHelp }}</span>
            </li>
            <li>{{ ctrans("Remove this window: click the three dots at the top right of this window, then Uninstall. No dots? In Chrome, open chrome://apps, right-click Verba and choose Remove from Chrome.") }}</li>
        </ol>
    </section>
    <section v-else-if="visible" class="mx-2 my-2 rounded-lg bg-[var(--desk-chip)] px-3 py-2.5 text-[13px] text-[var(--desk-text)]" :aria-label="ctrans('Verba notifications on this device')">
        <div class="flex items-start gap-2">
            <DeskIcon class="mt-0.5 text-lg" />
            <p class="min-w-0 flex-1 font-bold text-[var(--desk-strong)]">{{ ctrans("Verba notifications on this device") }}</p>
            <button type="button" class="shrink-0 rounded p-0.5 hover:bg-[var(--desk-hover)]" :aria-label="ctrans('Not now')" v-tooltip="ctrans('Not now')" @click="dismiss">
                <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
            </button>
        </div>
        <p class="mt-1">
            {{ ctrans("Messages reach you here even when Aiku is closed.") }}
        </p>
        <div class="mt-2 flex flex-wrap gap-2">
            <Button v-if="offersPush" type="tertiary" size="xs" class="!border-transparent !bg-[var(--desk-strong)] !text-[var(--desk-sidebar)]" :label="ctrans('Turn on notifications')" :loading="busy" @click="enable()">
                <template #icon><FontAwesomeIcon icon="fal fa-bell" class="text-green-600" fixed-width aria-hidden="true" /></template>
            </Button>
        </div>
        <p v-if="failed" class="mt-1 text-xs text-red-300">{{ ctrans("Could not change notifications on this device") }}</p>
    </section>
</template>
