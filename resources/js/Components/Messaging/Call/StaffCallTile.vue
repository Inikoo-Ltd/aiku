<script setup lang="ts">
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faMicrophoneSlash, faThumbtack } from "@fal"
import Image from "@/Common/Components/Image.vue"
import StaffCallTrack from "@/Components/Messaging/Call/StaffCallTrack.vue"
import StaffCallMuteMark from "@/Components/Messaging/Call/StaffCallMuteMark.vue"
import { ctrans } from "@/Composables/useTrans"
import type { Track } from "livekit-client"

library.add(faMicrophoneSlash, faThumbtack)

export interface StaffCallTileData {
    key: string
    name: string
    isGuest: boolean
    initial: string
    camera: Track | null
    isLocal: boolean
    isSpeaking: boolean
    isMuted: boolean
    isHostMuted?: boolean
    signal: { bars: number; colour: string; label: string } | null
}

withDefaults(defineProps<{
    tile: StaffCallTileData
    mirror?: boolean
    big?: boolean
    avatar?: object | null
    signalLeft?: boolean
    pinned?: boolean
    fit?: "cover" | "contain"
    tooltips?: boolean
}>(), { tooltips: true, fit: "cover" })
</script>

<template>
    <div class="overflow-hidden rounded bg-gray-800">
        <div class="absolute inset-0 flex items-center justify-center">
            <span class="flex items-center justify-center overflow-hidden rounded-full bg-gray-600 font-semibold" :class="big ? 'h-28 w-28 text-4xl' : 'h-10 w-10 text-lg'">
                <Image v-if="avatar" :src="avatar" :alt="tile.name" image-cover />
                <template v-else>{{ tile.initial }}</template>
            </span>
        </div>
        <StaffCallTrack v-if="tile.camera" :track="tile.camera" :mirror="mirror" :fit="fit" class="absolute inset-0" />
        <span class="pointer-events-none absolute inset-0 rounded ring-4 ring-inset transition duration-150" :class="tile.isSpeaking ? 'ring-green-400' : 'ring-transparent'" aria-hidden="true" />
        <span v-if="tile.signal" v-tooltip="tooltips ? tile.signal.label : null" class="absolute top-1 flex h-3 items-end gap-px rounded bg-black/50 px-1 py-0.5" :class="signalLeft ? 'left-1' : 'right-1'" :aria-label="tile.signal.label">
            <span v-for="bar in 3" :key="bar" class="w-0.5 rounded-sm" :class="[bar <= tile.signal.bars ? tile.signal.colour : 'bg-white/30', bar === 1 ? 'h-1' : bar === 2 ? 'h-1.5' : 'h-2']" />
        </span>
        <span class="absolute bottom-1 left-1 flex max-w-[90%] items-center gap-1 truncate rounded bg-black/60 px-1.5 py-0.5 text-xs">
            <FontAwesomeIcon v-if="pinned" icon="fal fa-thumbtack" class="text-[var(--app-accent-muted)]" fixed-width :aria-label="ctrans('Pinned')" />
            <StaffCallMuteMark v-if="tile.isMuted || tile.isHostMuted" :by-host="!!tile.isHostMuted" :tooltips="tooltips" />
            {{ tile.name }}
            <span v-if="tile.isGuest" class="rounded bg-white/20 px-1 text-[10px] uppercase">{{ ctrans("Guest") }}</span>
        </span>
    </div>
</template>
