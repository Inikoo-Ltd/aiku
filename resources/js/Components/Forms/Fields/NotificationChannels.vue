<script setup lang="ts">
import { computed } from "vue"
import { ctrans } from "@/Composables/useTrans"
import { isIosDevice, isPushSupported, isStandaloneApp, useWebPushDevice } from "@/Composables/useWebPushDevice"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import {
    faCircle, faCheckDouble, faCommentLines, faAt, faQuestionCircle, faBell,
    faTruckLoading, faTags, faHourglassHalf, faClipboardCheck, faFileInvoice, faFileInvoiceDollar, faPassport, faCoins, faShippingFast,
    faCartPlus, faMoneyCheckAlt, faThumbsUp, faThumbsDown, faHandHoldingUsd, faBan, faTimesCircle, faUndo, faBoxCheck,
    faTree, faHourglassEnd, faIndustryAlt, faHandPointRight, faLightbulbOn, faPaperclip, faList,
    faChartLineDown, faLock, faUserClock, faPhoneAlt, faBoxOpen, faStar, faExclamationTriangle, faCalendarCheck, faCalendarAlt,
    faArchive, faBowlingBall, faBoxes, faShoppingCart,
} from "@fal"
import { faCheckCircle as fasCheckCircle } from "@fas"
import { library } from "@fortawesome/fontawesome-svg-core"
library.add(
    faCircle, faCheckDouble, faCommentLines, faAt, faQuestionCircle, faBell, fasCheckCircle,
    faTruckLoading, faTags, faHourglassHalf, faClipboardCheck, faFileInvoice, faFileInvoiceDollar, faPassport, faCoins, faShippingFast,
    faCartPlus, faMoneyCheckAlt, faThumbsUp, faThumbsDown, faHandHoldingUsd, faBan, faTimesCircle, faUndo, faBoxCheck,
    faTree, faHourglassEnd, faIndustryAlt, faHandPointRight, faLightbulbOn, faPaperclip, faList,
    faChartLineDown, faLock, faUserClock, faPhoneAlt, faBoxOpen, faStar, faExclamationTriangle, faCalendarCheck, faCalendarAlt,
    faArchive, faBowlingBall, faBoxes, faShoppingCart,
)

type Push = {
    public_key: string | null
    devices_count: number
    store_route: { name: string }
    delete_route: { name: string }
}

const props = defineProps<{
    form: any
    fieldName: string
    options?: any
    fieldData: {
        events: { value: string, label: string, icon?: string }[]
        channels: { value: string, label: string, available?: boolean, unavailable_reason?: string, push?: Push }[]
    }
}>()

const push = computed(() => props.fieldData.channels.find(channel => channel.push)?.push)

const { permission, endpoint: deviceEndpoint, busy: isBusy, failed, enable, disable } = useWebPushDevice()
const pushError = computed((): string | null => failed.value ? ctrans("Could not change notifications on this device") : null)

const browserBlockedReason = computed((): string | null => {
    if (isIosDevice && !isStandaloneApp) {
        return ctrans("On iPhone or iPad, add Aiku to your home screen (Share → Add to Home Screen) and open it from there")
    }
    if (!isPushSupported) {
        return ctrans("This browser does not support notifications")
    }
    if (permission.value === "denied") {
        return ctrans("Notifications are blocked for Aiku in this browser's site settings")
    }
    return null
})

const channelAvailable = (channel: { value: string, available?: boolean }): boolean => channel.available !== false && !(channel.value === "browser" && browserBlockedReason.value)

const channelReason = (channel: { value: string, available?: boolean, unavailable_reason?: string }): string | undefined => {
    if (channel.available === false) {
        return channel.unavailable_reason
    }
    return channel.value === "browser" ? browserBlockedReason.value ?? undefined : undefined
}

const isChosen = (event: string, channel: string): boolean => (props.form[props.fieldName]?.[event] ?? []).includes(channel)

const toggle = (event: string, channel: string) => {
    const current: string[] = props.form[props.fieldName]?.[event] ?? []
    props.form[props.fieldName] = {
        ...props.form[props.fieldName],
        [event]: isChosen(event, channel) ? current.filter(value => value !== channel) : [...current, channel],
    }
}
</script>

<template>
    <div class="w-full">
        <div
            v-for="event in fieldData.events"
            :key="event.value"
            class="grid grid-cols-1 sm:grid-cols-2 gap-x-1.5 px-2 items-center border-b border-gray-200 even:bg-gray-50"
        >
            <div class="flex items-center gap-x-1.5 py-3 text-gray-700">
                <FontAwesomeIcon v-if="event.icon" :icon="event.icon" class="text-gray-400" fixed-width aria-hidden="true" />
                {{ event.label }}
            </div>

            <div class="flex flex-wrap items-center gap-x-4 pb-2 sm:pb-0">
                <button
                    v-for="channel in fieldData.channels"
                    :key="channel.value"
                    type="button"
                    role="checkbox"
                    :aria-checked="channelAvailable(channel) && isChosen(event.value, channel.value)"
                    :aria-disabled="!channelAvailable(channel)"
                    v-tooltip="channelReason(channel)"
                    @click.prevent="channelAvailable(channel) && toggle(event.value, channel.value)"
                    class="group flex items-center gap-x-1.5 rounded-md py-2 px-3 font-medium cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--app-accent)]"
                    :class="!channelAvailable(channel) ? 'cursor-not-allowed opacity-40' : ''"
                >
                    <FontAwesomeIcon v-if="channelAvailable(channel) && isChosen(event.value, channel.value)" icon="fas fa-check-circle" class="text-green-500" fixed-width aria-hidden="true" />
                    <FontAwesomeIcon v-else icon="fal fa-circle" class="text-gray-400 group-hover:text-gray-700" fixed-width aria-hidden="true" />
                    <span class="text-gray-700">{{ channel.label }}</span>
                </button>
            </div>
        </div>

        <div v-if="push?.public_key" class="flex flex-wrap items-center gap-x-3 gap-y-1 px-2 py-3 text-gray-700">
            <FontAwesomeIcon icon="fal fa-bell" class="text-gray-400" fixed-width aria-hidden="true" />
            <template v-if="browserBlockedReason">
                <span class="text-gray-500">{{ browserBlockedReason }}</span>
            </template>
            <template v-else-if="deviceEndpoint">
                <span>{{ ctrans("Browser notifications are on for this device") }}</span>
                <button type="button" :disabled="isBusy" @click.prevent="disable()" class="font-medium text-[var(--app-accent)] hover:underline disabled:opacity-50">
                    {{ ctrans("Turn off") }}
                </button>
            </template>
            <template v-else>
                <button type="button" :disabled="isBusy" @click.prevent="enable(push.public_key)" class="rounded-md bg-[var(--app-accent)] px-3 py-1.5 font-medium text-[var(--app-accent-text)] hover:bg-[var(--app-accent-strong)] disabled:opacity-50">
                    {{ ctrans("Enable browser notifications on this device") }}
                </button>
                <span v-if="push.devices_count" class="text-gray-500">{{ ctrans(":count other devices enabled", { count: String(push.devices_count) }) }}</span>
            </template>
            <span v-if="pushError" class="text-red-600">{{ pushError }}</span>
        </div>
    </div>
</template>
