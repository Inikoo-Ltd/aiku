<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 19 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head } from "@inertiajs/vue3"
import { computed } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faDesktop } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import { useColorTheme } from "@/Composables/useStockList"
import { setColorStyleRoot } from "@/Composables/useApp"
import { useAppAccentVariables } from "@/Composables/useAppAccent"

library.add(faDesktop)

defineOptions({ layout: (_h: unknown, page: unknown) => page })

const props = defineProps<{
    title: string
    downloads: { platform: string; label: string; url: string }[]
}>()

setColorStyleRoot(useColorTheme[0])
useAppAccentVariables(() => useColorTheme[0])

const ownPlatform = /Windows/i.test(navigator.userAgent) ? "windows" : /Mac/i.test(navigator.userAgent) ? "darwin" : /Linux|X11/i.test(navigator.userAgent) ? "linux" : null
const ownDownloads = computed(() => props.downloads.filter((download) => ownPlatform && download.platform.startsWith(ownPlatform)))
const shownDownloads = computed(() => ownDownloads.value.length ? ownDownloads.value : props.downloads)
const firstOpenHelp = ownPlatform === "darwin" ? ctrans("On a Mac, if it says Apple could not verify Verba: click Done, open System Settings, then Privacy & Security, scroll down and click Open Anyway.") : ownPlatform === "windows" ? ctrans("On Windows, if it says Windows protected your PC: click More info, then Run anyway.") : null
</script>

<template>
    <Head :title="title" />
    <div class="flex min-h-screen items-center justify-center bg-gray-50 px-4">
        <div class="w-full max-w-md rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
            <span class="mx-auto grid h-12 w-12 place-items-center rounded-xl bg-[var(--app-accent-soft)] text-xl text-[var(--app-accent)]">
                <FontAwesomeIcon icon="fal fa-desktop" fixed-width aria-hidden="true" />
            </span>
            <h1 class="mt-4 text-center text-lg font-semibold text-gray-900">{{ ctrans("Verba is now Verba Desktop") }}</h1>
            <p class="mt-1 text-center text-sm text-gray-600">{{ ctrans("This Verba window from Chrome no longer works.") }}</p>

            <ol class="mt-5 list-decimal space-y-3 pl-5 text-sm text-gray-700">
                <li>
                    {{ ctrans("Download Verba Desktop and install it.") }}
                    <span class="mt-2 flex flex-wrap gap-2">
                        <a
                            v-for="download in shownDownloads"
                            :key="download.platform"
                            :href="download.url"
                            class="flex items-center gap-1.5 rounded-md bg-[var(--app-accent)] px-3 py-1.5 text-xs font-semibold text-[var(--app-accent-text)] hover:bg-[var(--app-accent-strong)]"
                        >
                            <FontAwesomeIcon icon="fal fa-desktop" fixed-width aria-hidden="true" />
                            {{ ctrans("Download Verba Desktop") }}<span v-if="shownDownloads.length > 1" class="font-normal">· {{ download.label }}</span>
                        </a>
                    </span>
                </li>
                <li>
                    {{ ctrans("Open Verba Desktop and sign in.") }}
                    <span v-if="firstOpenHelp" class="mt-1 block text-xs text-gray-500">{{ firstOpenHelp }}</span>
                </li>
                <li>{{ ctrans("Remove this window: click the three dots at the top right of this window, then Uninstall. No dots? In Chrome, open chrome://apps, right-click Verba and choose Remove from Chrome.") }}</li>
            </ol>
        </div>
    </div>
</template>
