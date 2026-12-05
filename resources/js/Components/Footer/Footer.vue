<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 19 Sep 2023 15:25:16 Malaysia Time, Pantai Lembeng, Bali, Indonesia
  - Copyright (c) 2023, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import FooterCurrency from '@/Components/Footer/FooterCurrency.vue'
import FooterBorrowPermissions from '@/Components/Footer/FooterBorrowPermissions.vue'
import ChangeBubble from '@/Components/Utils/ChangeBubble.vue'
import { faHeart, faComputerClassic } from '@fas'
import { faShieldCheck, faFileAlt, faKey } from '@fal'
import { faDiscord } from '@fortawesome/free-brands-svg-icons'
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { ctrans } from "@/Composables/useTrans"
import { computed, inject, ref } from 'vue'
import { layoutStructure } from '@/Composables/useLayoutStructure'
import TimezoneDisplay from './TimezoneDisplay.vue'
import FooterServers from './FooterServers.vue'
import ChatTabs from '@/Components/Messaging/ChatTabs.vue'
import { useFormatTime } from '@/Composables/useFormatTime.js'
import { Link } from '@inertiajs/vue3'


const layout = inject('layout', layoutStructure)

library.add(faHeart, faComputerClassic, faDiscord, faShieldCheck, faFileAlt, faKey)

const info = ref<HTMLElement | null>(null)
const chatTabs = ref<InstanceType<typeof ChatTabs> | null>(null)
const isCovered = ref(false)
const checkCovered = () => {
    isCovered.value = !!chatTabs.value?.canCollapse && !!info.value && info.value.scrollHeight > info.value.clientHeight
}
const showWholeBar = (event: MouseEvent) => {
    checkCovered()
    if (!isCovered.value) return
    event.preventDefault()
    chatTabs.value?.collapse()
    isCovered.value = false
}

const deploymentTooltip = computed(() => {
    const hash = layout?.app?.last_deployment_hash
    const deployedAt = layout?.app?.last_deployment_at

    return [
        `${layout?.user?.username}@${hash ? hash.slice(0, 7) : '—'}`,
        deployedAt
            ? ctrans('Deployed') + ' ' + useFormatTime(deployedAt, { formatTime: 'PPpp', timeZone: layout?.user?.timezone })
            : null,
    ].filter(Boolean).join(' · ')
})

</script>

<template>
    <footer id="grp_footer" class="z-20 fixed w-screen md:max-w-[calc(100%_-_var(--chat-pane,0px))] bottom-0 left-0 text-white bg-black transition-all duration-300 ease-in-out" :class="layout?.messagingSidebar?.show ? 'md:pr-56' : (layout?.messagingSidebar?.micro ? 'md:pr-6' : 'md:pr-12')">
        <!-- Helper: Product background (close popup purpose) -->
        <div class="flex justify-between">
            <!-- Left: what does not fit beside the chat tabs wraps out of sight, last item first; the logo always stays -->
            <div ref="info" class="flex h-5 min-w-10 flex-1 flex-wrap content-start gap-x-4 overflow-hidden pl-4 text-xs text-slate-400 [&>*]:h-5">
                <a href="https://aiku.io/" target="_blank" rel="noopener" :aria-label="isCovered ? ctrans('Show the whole bar') : 'aiku.io'"
                    v-tooltip="isCovered ? ctrans('Show the whole bar') : 'aiku.io'"
                    class="flex shrink-0 items-center" @mouseenter="checkCovered" @focus="checkCovered" @click="showWholeBar">
                    <img class="h-3 select-none" src="/art/invader.svg" alt="aiku" />
                </a>
                <Link
                    :href="route('grp.deploys')"
                    v-tooltip="deploymentTooltip"
                    class="flex items-center font-normal leading-none tabular-nums hover:text-white">
                    {{ layout?.app?.last_deployment_version ?? ctrans('unreleased') }}
                </Link>
                <Link :href="route('grp.docs')" v-tooltip="ctrans('Docs')" aria-label="Docs" class="flex items-center leading-none hover:text-white">
                    <FontAwesomeIcon icon="fal fa-file-alt" fixed-width aria-hidden="true" />
                </Link>
                <Link :href="route('grp.what_aiku_records')" v-tooltip="ctrans('What Aiku records')" :aria-label="ctrans('What Aiku records')" data-track="footer:what_aiku_records" class="-ml-2.5 flex items-center leading-none hover:text-white">
                    <FontAwesomeIcon icon="fal fa-shield-check" fixed-width aria-hidden="true" />
                </Link>
                <span class="hidden items-center whitespace-nowrap xl:flex"
                    v-tooltip="ctrans('With help from the teams in the UK, Spain and Slovakia')">
                    {{ ctrans('Made with') }}
                    <FontAwesomeIcon icon='fas fa-heart' class="text-pink-500 mx-1" fixed-width aria-hidden='true' />
                    {{ ctrans('and') }}
                    <FontAwesomeIcon icon='fas fa-computer-classic' class="mx-1" fixed-width aria-hidden='true' /> {{ 'in KL|Bali' }}
                </span>

                <TimezoneDisplay />

                <FooterServers v-if="layout?.can_view_devops" class="hidden md:flex" />
            </div>

            <ChatTabs ref="chatTabs" />

            <!-- Right: Tab Section -->
            <div class="flex shrink-0 items-center text-sm mr-4 md:mr-0">
                <div id="help-articles" class="h-full">

                </div>
                <div id="clone-from-master-progress" class="h-full">

                </div>
               <!--  <FooterCurrency /> -->
                <ChangeBubble v-if="layout?.second_factor_prompt" name="set-up-passkey-or-2fa" released="2026-11-24" :days="60"
                    :text="ctrans('Please set up a passkey or two-factor authentication on your profile, to keep payments safe')">
                    <Link :href="route('grp.profile.edit')" class="flex h-full items-center gap-x-1 px-2 text-amber-500 hover:text-amber-400">
                        <FontAwesomeIcon icon="fal fa-key" fixed-width aria-hidden="true" />
                        <span class="hidden md:inline whitespace-nowrap">{{ ctrans('Set up passkey') }}</span>
                    </Link>
                </ChangeBubble>
                <FooterBorrowPermissions />
            </div>
        </div>
    </footer>
</template>
