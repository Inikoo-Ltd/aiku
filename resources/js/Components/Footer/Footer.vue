<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 19 Sep 2023 15:25:16 Malaysia Time, Pantai Lembeng, Bali, Indonesia
  - Copyright (c) 2023, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import FooterLanguage from '@/Components/Footer/FooterLanguage.vue'
import FooterCurrency from '@/Components/Footer/FooterCurrency.vue'
import FooterBorrowPermissions from '@/Components/Footer/FooterBorrowPermissions.vue'
import FooterLogout from '@/Components/Footer/FooterLogout.vue'
import ChangeBubble from '@/Components/Utils/ChangeBubble.vue'
import { faHeart, faComputerClassic } from '@fas'
import { faCommentAlt, faFileAlt, faKey } from '@fal'
import { faDiscord } from '@fortawesome/free-brands-svg-icons'
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { ctrans } from "@/Composables/useTrans"
import { computed, inject } from 'vue'
import { layoutStructure } from '@/Composables/useLayoutStructure'
import TimezoneDisplay from './TimezoneDisplay.vue'
import FooterServers from './FooterServers.vue'
import { useFormatTime } from '@/Composables/useFormatTime.js'
import { useChatRoute } from '@/Composables/useChatRoute'
import { Link } from '@inertiajs/vue3'


const layout = inject('layout', layoutStructure)

library.add(faHeart, faComputerClassic, faDiscord, faCommentAlt, faFileAlt, faKey)

const chatRoute = useChatRoute()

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
    <footer id="grp_footer" class="z-20 fixed w-screen md:max-w-[calc(100%_-_var(--chat-pane,0px))] bottom-0 left-0 text-white bg-black transition-all duration-300 ease-in-out" :class="layout?.messagingSidebar?.show ? 'md:pr-56' : (layout?.messagingSidebar?.micro ? 'md:pr-4' : 'md:pr-12')">
        <!-- Helper: Product background (close popup purpose) -->
        <div class="flex justify-between">
            <!-- Left: Logo Section -->
            <div class="pl-4 flex gap-x-4 text-slate-400 text-xs">
                <div class="flex items-center gap-x-1.5">
                    <Link
                        :href="route('grp.deploys')"
                        v-tooltip="deploymentTooltip"
                        class="py-1 font-normal leading-none tabular-nums hover:text-white">
                        {{ layout?.app?.last_deployment_version ?? ctrans('unreleased') }}
                    </Link>
                    <Link :href="route('grp.docs')" v-tooltip="ctrans('Docs')" aria-label="Docs" class="py-1 leading-none hover:text-white">
                        <FontAwesomeIcon icon="fal fa-file-alt" fixed-width aria-hidden="true" />
                    </Link>
                    <a href="https://aiku.io/" target="_blank" rel="noopener" aria-label="aiku.io" class="hidden xl:inline">
                        <img class="h-3 select-none inline pl-1 pr-1" src="/art/invader.svg" alt="aiku" />
                    </a>
                    <span class="hidden xl:inline whitespace-nowrap"
                        v-tooltip="ctrans('With help from the teams in the UK, Spain and Slovakia')">
                        {{ ctrans('Made with') }}
                        <FontAwesomeIcon icon='fas fa-heart' class="text-pink-500 mx-1" fixed-width aria-hidden='true' />
                        {{ ctrans('and') }}
                        <FontAwesomeIcon icon='fas fa-computer-classic' class="mx-1" fixed-width aria-hidden='true' /> {{ 'in KL|Bali' }}
                    </span>
                </div>
                
                <div class="hidden sm:block">
                    <TimezoneDisplay />
                </div>

                <FooterServers v-if="layout?.can_view_devops" class="hidden md:flex" />
            </div>

            <!-- Right: Tab Section -->
            <div class="flex items-center text-sm mr-4">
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
                <Link v-if="layout?.user?.is_engineer" :href="route(chatRoute.name, chatRoute.parameters)" v-tooltip="ctrans('Chat with customers')" :aria-label="ctrans('CRM Chat')" class="inline-flex h-full items-center gap-x-1 px-3 text-gray-200 hover:bg-gray-800">
                    <FontAwesomeIcon icon="fal fa-comment-alt" class="text-xs" fixed-width aria-hidden="true" />
                    <span class="hidden text-xs font-extralight leading-none md:inline">{{ ctrans('CRM Chat') }}</span>
                </Link>
                <FooterBorrowPermissions />
                <FooterLanguage />
                <ChangeBubble name="logout-moved-to-footer" released="2026-11-24" :text="ctrans('Log out has moved here, from the bottom of the left menu')">
                    <FooterLogout />
                </ChangeBubble>
            </div>
        </div>
    </footer>
</template>
