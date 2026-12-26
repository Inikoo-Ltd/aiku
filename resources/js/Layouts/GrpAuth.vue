<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 04 Apr 2023 08:47:34 Malaysia Time, Sanur, Bali, Indonesia
  - Copyright (c) 2023, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { ctrans } from "@/Composables/useTrans"
import { onBeforeUnmount, provide } from "vue"
import { useLayoutStore } from "@/Stores/layout"
import { usePage } from '@inertiajs/vue3'
import { loadLanguageAsync } from 'laravel-vue-i18n'
import ScreenWarning from "@/Components/Utils/ScreenWarning.vue"
import { watercolourBackground } from "@/Composables/useWatercolourBackground"
import { Head } from "@inertiajs/vue3"
import AuthMascotFooter from "@/Components/Auth/AuthMascotFooter.vue"
import AuthQuote from "@/Components/Auth/AuthQuote.vue"
import { resetAppTitleSuffix, useAppTitleSuffix } from "@/Composables/useAppTitle"
import { isChristmasSeason } from "@/Composables/useSeason"
import { useLightOnly } from "@/Composables/useAppearance"
import Snowfall from "@/Components/Seasonal/Snowfall.vue"
import SantaHat from "@/Components/Seasonal/SantaHat.vue"

const props = defineProps<{
    brandName?: string
}>()

provide('layout', useLayoutStore())

if (usePage().props.language) {
    loadLanguageAsync(usePage().props.language)
}

const layout = useLayoutStore()
const publicSiteUrl = typeof window !== 'undefined' ? `${window.location.protocol}//${window.location.hostname.replace(/^app\./, '')}` : '/'

const background = watercolourBackground()

useLightOnly()

const isChristmas = isChristmasSeason()

if (props.brandName) {
    useAppTitleSuffix(props.brandName)
    onBeforeUnmount(resetAppTitleSuffix)
}
</script>

<template>
    <ScreenWarning v-if="usePage().props.environment === 'staging'" large />
    <div :style="{'background-image': background, 'background-size': 'cover', 'background-position': 'center'}"
          class="relative min-h-[100dvh] w-screen overflow-hidden flex items-center justify-center bg-[#fbf7ee] sm:px-6 lg:px-8">
        <Head><link rel="stylesheet" href="https://fonts.bunny.net/css?family=caveat:400&display=swap" /></Head>
        <Snowfall v-if="isChristmas" pile="bottom-0 h-24" :count="50" :max-size="28" outline="0 0 1px rgba(60, 80, 110, 0.9), 0 0 5px rgba(60, 80, 110, 0.45)" />
        <AuthQuote v-if="!brandName" :public-site-url="publicSiteUrl" />
        <a v-if="!brandName" :href="publicSiteUrl" class="absolute top-8 left-10 flex items-center gap-x-3 select-none hover:opacity-80" :title="ctrans('About aiku')">
            <span class="relative">
                <img class="h-14 w-auto" src="/art/invader-sketch.svg" alt="aiku" fetchpriority="high" decoding="async" />
                <SantaHat v-if="isChristmas" class="absolute -top-5 left-2 w-10 -rotate-12" />
            </span>
            <span style="font-family: Georgia, 'Times New Roman', serif" class="text-4xl font-semibold text-[#1c1b22] leading-none tracking-tight">aiku</span>
        </a>

        <div class="mx-auto -translate-y-4 sm:-translate-y-6 md:w-full max-w-md">
            <slot name="above" />
            <div class="relative bg-white/80 backdrop-blur-sm py-8 px-4 rounded-lg md:px-10 border border-[#1c1b22]/10 shadow-[0_8px_30px_rgba(28,27,34,0.08)]">
                <slot />
            </div>
            <slot name="below" />
        </div>

        <AuthMascotFooter v-if="!brandName" :public-site-url="publicSiteUrl" />
    </div>
</template>
