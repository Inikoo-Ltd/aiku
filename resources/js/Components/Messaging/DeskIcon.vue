<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { useStaffCalls } from "@/Stores/staff-calls"
import { useStaffMessaging } from "@/Stores/staff-messaging"

const props = withDefaults(defineProps<{ mono?: boolean, unread?: boolean, waiting?: boolean, empty?: boolean }>(), { unread: undefined })

const calls = useStaffCalls()
const messaging = useStaffMessaging()
const hasSomethingToRead = computed(() => props.unread ?? (messaging.totalUnread > 0 || messaging.slackDesks.some((desk) => desk.mentions > 0)))
const palette = ["#7c5cff", "#ff5a7a"]
const soundWaves = [
    { d: "M61 31.4A29 29 0 0 1 84.6 55", colour: palette[1] },
    { d: "M63.1 19.6A41 41 0 0 1 96.4 52.9", colour: palette[0] },
]

const isVideoCall = computed(() => !!calls.active && calls.active.call.kind !== "voice")
const isVoiceCall = computed(() => !!calls.active && !isVideoCall.value)

const parting = ref(false)
watch(() => !!calls.active, (isOnCall, wasOnCall) => {
    if (wasOnCall && !isOnCall) {
        parting.value = true
        setTimeout(() => (parting.value = false), 900)
    }
})

const balls = computed(() => {
    if (isVoiceCall.value) {
        return [{ cx: 34, cy: 46, r: 22 }, { cx: 56, cy: 60, r: 19 }]
    }
    if (parting.value) {
        return [{ cx: 14, cy: 50, r: 14 }, { cx: 86, cy: 50, r: 14 }]
    }
    return [{ cx: 38, cy: 41, r: 30 }, { cx: 66, cy: 60, r: 27 }]
})

const isAlertBall = (index: number) => index === 1 && !isVoiceCall.value
const isHollow = (index: number) => props.empty || (isAlertBall(index) && props.waiting && !hasSomethingToRead.value)
const fill = (index: number) => {
    if (isAlertBall(index)) {
        return hasSomethingToRead.value ? palette[1] : (props.mono ? "currentColor" : "#9a9ab8")
    }
    return props.mono ? "currentColor" : palette[index]
}
const opacity = (index: number) => props.mono ? (isAlertBall(index) && hasSomethingToRead.value ? 1 : (index % 2 ? 0.55 : 1)) : (index === 1 && !isVoiceCall.value ? 0.85 : 1)
const waveColour = (colour: string) => props.mono ? "currentColor" : colour
</script>

<template>
    <svg viewBox="0 0 100 100" width="1em" height="1em" class="inline-block shrink-0 align-[-0.125em] overflow-visible" aria-hidden="true">
        <g v-if="isVideoCall">
            <rect x="8" y="18" width="84" height="64" rx="18" fill="none" :stroke="fill(0)" stroke-width="10" />
            <circle cx="50" cy="50" r="13" :fill="fill(1)" class="desk-pulse" />
        </g>
        <g v-else>
            <circle v-for="(ball, index) in balls" :key="index" v-bind="isHollow(index) ? { ...ball, r: ball.r - 3.5 } : ball" :fill="isHollow(index) ? 'none' : fill(index)" :stroke="isHollow(index) ? (props.empty ? 'currentColor' : fill(index)) : undefined" :stroke-width="isHollow(index) ? 6.5 : undefined" shape-rendering="geometricPrecision" :fill-opacity="isHollow(index) ? undefined : opacity(index)" class="desk-circle" :style="{ opacity: parting ? 0.6 : 1 }" />
            <template v-if="isVoiceCall">
                <path v-for="(wave, index) in soundWaves" :key="wave.d" :d="wave.d" fill="none" :stroke="waveColour(wave.colour)" stroke-width="6" stroke-linecap="round" class="desk-wave" :style="{ animationDelay: `${index * 0.3}s` }" />
            </template>
        </g>
    </svg>
</template>

<style scoped>
.desk-circle {
    transition: cx 0.6s cubic-bezier(0.34, 1.56, 0.64, 1), cy 0.6s cubic-bezier(0.34, 1.56, 0.64, 1), r 0.6s ease, opacity 0.6s ease;
}

.desk-wave {
    animation: desk-wave 1.4s ease-in-out infinite;
}

@keyframes desk-wave {
    50% {
        opacity: 0.25;
    }
}

.desk-pulse {
    transform-origin: 50px 50px;
    animation: desk-pulse 1.6s ease-in-out infinite;
}

@keyframes desk-pulse {
    50% {
        transform: scale(1.35);
    }
}

@media (prefers-reduced-motion: reduce) {
    .desk-wave,
    .desk-pulse {
        animation: none;
    }
}
</style>
